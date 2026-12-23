package cz.supzavody.fotofinis;

import android.Manifest;
import android.app.AlertDialog;
import android.content.DialogInterface;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.graphics.Typeface;
import android.os.Handler;
import android.text.InputType;
import android.view.View;
import android.view.ViewGroup;
import android.widget.ArrayAdapter;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.Spinner;
import android.widget.TextView;
import android.widget.Toast;

import org.json.JSONObject;

import java.util.ArrayList;
import java.util.Comparator;
import java.util.List;
import java.util.Locale;

/**
 * 0.7: úvodní část aplikace – přihlášení PINem časomíry, volba kamery a tlačítko do kamery přes celou obrazovku (CamActivity).
 * Spojení se serverem a neodeslaný pás jsou ve Store (sdílí je obě obrazovky).
 */
class Finish {
    static final int REQ_CAM = 2;

    /** Sdílený stav aplikace. */
    static class Store {
        static Api api;
        static JSONObject pending;   // neodeslaný pás
        static String pendingInfo = "";

        static Api api(SharedPreferences p) { if (api == null) api = new Api(p); return api; }
    }

    final MainActivity a;
    final Api api;
    final Handler ui;
    final LinearLayout root;
    TextView raceV, clockV, pendV, measV;
    Spinner camS;
    Button openBtn, recBtn;
    final List<MainActivity.Opt> opts = new ArrayList<MainActivity.Opt>();

    Finish(MainActivity a) {
        this.a = a;
        api = Store.api(a.prefs);
        ui = new Handler(a.getMainLooper());
        root = new LinearLayout(a);
        root.setOrientation(LinearLayout.VERTICAL);
        build();
        showRace();
        if (api.loggedIn()) clock();
    }

    void build() {
        a.text(root, "📷 Foto finiš", 20, true);
        LinearLayout r1 = new LinearLayout(a);
        r1.setOrientation(LinearLayout.HORIZONTAL);
        root.addView(r1);
        raceV = new TextView(a); raceV.setTextSize(14); raceV.setTextColor(Color.rgb(15, 23, 42));
        r1.addView(raceV, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 2));
        Button lb = new Button(a); lb.setText("Přihlásit PINem"); lb.setAllCaps(false);
        lb.setOnClickListener(new View.OnClickListener() { public void onClick(View v) { loginDialog(); } });
        r1.addView(lb, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
        clockV = a.text(root, "", 12, false);
        a.text(root, "Kamera", 14, true);
        camS = new Spinner(a);
        root.addView(camS);
        measV = a.text(root, "", 12, false);   // 0.13: naposledy naměřené snímky/s pro vybranou volbu
        camS.setOnItemSelectedListener(new android.widget.AdapterView.OnItemSelectedListener() {
            public void onItemSelected(android.widget.AdapterView<?> p, View v, int pos, long id) { showMeas(); }
            public void onNothingSelected(android.widget.AdapterView<?> p) { }
        });
        openBtn = new Button(a);
        openBtn.setText("📷 Otevřít kameru"); openBtn.setAllCaps(false); openBtn.setTextSize(20); openBtn.setTypeface(Typeface.DEFAULT_BOLD);
        openBtn.setTextColor(Color.WHITE); openBtn.setBackgroundColor(Color.rgb(8, 145, 178));
        openBtn.setOnClickListener(new View.OnClickListener() { public void onClick(View v) { open(); } });
        root.addView(openBtn, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, a.dp(64)));
        // 0.15: uložené záznamy (pás, video) – odeslání a nahrání na vyžádání
        recBtn = a.button(root, "🗂 Záznamy", new View.OnClickListener() { public void onClick(View v) { a.startActivity(new Intent(a, RecordsActivity.class)); } });
        pendV = a.text(root, "", 13, true);
        TextView hint = a.text(root, "Kamera se otevře přes celou obrazovku a otáčí se s telefonem. Rozjížďku vyberete nahoře, čáru A–B přetáhnete "
                + "v obraze, ⏺ / ⏹ dole. Pás se po zastavení sám složí a odešle k rozjížďce.", 12, false);
        hint.setTextColor(Color.rgb(100, 116, 139));
    }

    void showMeas() {
        Object o = camS.getSelectedItem();
        if (!(o instanceof MainActivity.Opt)) { measV.setText(""); return; }
        MainActivity.Opt op = (MainActivity.Opt) o;
        int m = a.prefs.getInt("ff_meas_" + op.label, 0);
        if (m <= 0) { measV.setText(""); measV.setTextColor(Color.rgb(100, 116, 139)); return; }
        boolean bad = m < op.fps * 0.6;
        measV.setText(bad ? "⚠ Naposledy naměřeno jen " + m + " snímků/s – tento telefon tak rychle aplikacím snímat nedovolí. Pro foto finiš použijte "
                + "zpomalené video z Fotoaparátu a nahrajte ho v administraci." : "Naposledy naměřeno " + m + " snímků/s ✓");
        measV.setTextColor(bad ? Color.rgb(185, 28, 28) : Color.rgb(21, 128, 61));
    }

    void resume() {
        showMeas();
        java.util.List<Records.Rec> l = Records.list(a);
        int todo = 0;
        for (Records.Rec x : l) if ((x.hasVideo() && !x.video()) || (!x.sent() && x.jpg.isFile())) todo++;
        recBtn.setText("🗂 Záznamy (" + l.size() + ")" + (todo > 0 ? " · " + todo + " k odeslání" : ""));
        showRace();
        pendV.setText(Store.pending != null ? "⚠ Neodeslaný pás " + Store.pendingInfo + " – odešle se po přihlášení nebo v kameře." : "");
    }

    void setOpts(List<MainActivity.Opt> all) {
        opts.clear();
        for (MainActivity.Opt o : all) if (o.lo == o.fps) opts.add(o);
        if (opts.isEmpty()) opts.addAll(all);
        // výchozí: zadní kamera, výška ≤ 720, nejvíc snímků/s
        java.util.Collections.sort(opts, new Comparator<MainActivity.Opt>() {
            public int compare(MainActivity.Opt x, MainActivity.Opt y) {
                int sx = (x.size.getHeight() <= 720 ? 1 : 0), sy = (y.size.getHeight() <= 720 ? 1 : 0);
                if (sx != sy) return sy - sx;
                if (x.fps != y.fps) return y.fps - x.fps;
                return y.size.getHeight() - x.size.getHeight();
            }
        });
        ArrayAdapter<MainActivity.Opt> ad = new ArrayAdapter<MainActivity.Opt>(a, android.R.layout.simple_spinner_item, opts);
        ad.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        camS.setAdapter(ad);
        String last = a.prefs.getString("ff_opt", "");
        for (int i = 0; i < opts.size(); i++) if (opts.get(i).label.equals(last)) camS.setSelection(i);
        if (opts.isEmpty()) { openBtn.setEnabled(false); openBtn.setText("Telefon zpomalené snímání nenabízí"); }
    }

    void open() {
        if (a.checkSelfPermission(Manifest.permission.CAMERA) != PackageManager.PERMISSION_GRANTED) {
            a.requestPermissions(new String[]{Manifest.permission.CAMERA}, REQ_CAM);
            return;
        }
        Object o = camS.getSelectedItem();
        if (!(o instanceof MainActivity.Opt)) return;
        MainActivity.Opt op = (MainActivity.Opt) o;
        a.prefs.edit().putString("ff_opt", op.label).apply();
        Intent i = new Intent(a, CamActivity.class);
        i.putExtra("id", op.id).putExtra("w", op.size.getWidth()).putExtra("h", op.size.getHeight())
                .putExtra("fps", op.fps).putExtra("lo", op.lo).putExtra("label", op.label);
        a.startActivity(i);
    }

    void showRace() {
        raceV.setText(api.loggedIn() ? "Závod: " + api.raceName : "Nepřihlášeno – pás zůstane jen v telefonu");
    }

    void toast(final String s) { ui.post(new Runnable() { public void run() { Toast.makeText(a, s, Toast.LENGTH_LONG).show(); } }); }

    void clock() {
        new Thread(new Runnable() {
            public void run() {
                String s;
                try { api.syncClock(); s = String.format(Locale.US, "Hodiny proti serveru: %+.0f ms (přesnost ±%.0f ms)", -api.off, api.err); }
                catch (Exception e) { s = "Hodiny proti serveru nejde ověřit: " + e.getMessage(); }
                final String fs = s;
                ui.post(new Runnable() { public void run() { clockV.setText(fs); } });
            }
        }).start();
    }

    void loginDialog() {
        final LinearLayout p = new LinearLayout(a);
        p.setOrientation(LinearLayout.VERTICAL);
        p.setPadding(a.dp(20), a.dp(8), a.dp(20), 0);
        final EditText url = new EditText(a);
        url.setHint("Adresa závodní aplikace");
        url.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_URI);
        url.setText(api.base.isEmpty() ? a.url.getText().toString() : api.base);
        p.addView(url);
        final Spinner rs = new Spinner(a);
        p.addView(rs);
        final EditText pin = new EditText(a);
        pin.setHint("PIN časomíry");
        pin.setInputType(InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_VARIATION_PASSWORD);
        p.addView(pin);
        final List<String[]> races = new ArrayList<String[]>();
        final Runnable load = new Runnable() {
            public void run() {
                final String u = url.getText().toString();
                new Thread(new Runnable() {
                    public void run() {
                        try {
                            api.base = Api.norm(u);
                            final List<String[]> r = api.races();
                            ui.post(new Runnable() {
                                public void run() {
                                    races.clear(); races.addAll(r);
                                    List<String> names = new ArrayList<String>();
                                    for (String[] x : r) names.add(x[1]);
                                    if (names.isEmpty()) names.add("(žádný závod s platným PINem)");
                                    rs.setAdapter(new ArrayAdapter<String>(a, android.R.layout.simple_spinner_dropdown_item, names));
                                }
                            });
                        } catch (Exception e) { toast("Závody nejde načíst: " + e.getMessage()); }
                    }
                }).start();
            }
        };
        url.setOnFocusChangeListener(new View.OnFocusChangeListener() { public void onFocusChange(View v, boolean f) { if (!f) load.run(); } });
        load.run();
        new AlertDialog.Builder(a).setTitle("Přihlášení PINem časomíry").setView(p)
                .setPositiveButton("Přihlásit", new DialogInterface.OnClickListener() {
                    public void onClick(DialogInterface d, int w) {
                        int i = rs.getSelectedItemPosition();
                        if (i < 0 || i >= races.size()) { toast("Vyberte závod"); return; }
                        final String slug = races.get(i)[0], pn = pin.getText().toString();
                        new Thread(new Runnable() {
                            public void run() {
                                try {
                                    api.login(slug, pn);
                                    ui.post(new Runnable() { public void run() { showRace(); } });
                                    clock();
                                    if (Store.pending != null) CamActivity.sendPending(api, null);
                                } catch (Exception e) { toast("Přihlášení: " + e.getMessage()); }
                            }
                        }).start();
                    }
                })
                .setNeutralButton("Odhlásit", new DialogInterface.OnClickListener() { public void onClick(DialogInterface d, int w) { api.logout(); showRace(); } })
                .setNegativeButton("Zrušit", null).show();
    }
}
