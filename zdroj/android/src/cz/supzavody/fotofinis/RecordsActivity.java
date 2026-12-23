package cz.supzavody.fotofinis;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.DialogInterface;
import android.content.SharedPreferences;
import android.graphics.Bitmap;
import android.graphics.BitmapFactory;
import android.graphics.Color;
import android.graphics.Typeface;
import android.media.MediaPlayer;
import android.media.PlaybackParams;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.util.TypedValue;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.widget.ArrayAdapter;
import android.widget.Button;
import android.widget.CheckBox;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.SeekBar;
import android.widget.Spinner;
import android.widget.TextView;
import android.widget.VideoView;

import org.json.JSONArray;

import java.io.File;
import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.List;
import java.util.Locale;

/**
 * 0.15 (2.9.74): 🗂 Záznamy – uložené foto finiše a videa v telefonu. Seznam (nejnovější nahoře) se stavem pásu a videa na serveru,
 * detail s pásem, přehráním videa (zpomaleně, po snímcích), odesláním pásu (i k jiné rozjížďce), nahráním videa a smazáním.
 * Nahoře ⬆ Nahrát všechna videa (volitelně jen přes Wi-Fi).
 */
public class RecordsActivity extends Activity {
    SharedPreferences prefs;
    Api api;
    Handler ui;
    LinearLayout listBox;
    TextView infoV, statusV;
    CheckBox wifiOnly;
    Button allBtn;
    ScrollView listView;
    List<Records.Rec> recs = new ArrayList<Records.Rec>();
    final List<String[]> heats = new ArrayList<String[]>();
    static volatile boolean uploading;
    static volatile String upUid = "";
    static volatile int upPct;
    Records.Rec open;   // otevřený detail
    MediaPlayer mp;
    VideoView vv;
    final SimpleDateFormat hms = new SimpleDateFormat("d. M. HH:mm:ss", Locale.US);

    int dp(float v) { return (int) TypedValue.applyDimension(TypedValue.COMPLEX_UNIT_DIP, v, getResources().getDisplayMetrics()); }

    TextView text(LinearLayout p, String s, float sp, boolean bold) {
        TextView t = new TextView(this);
        t.setText(s); t.setTextSize(sp); t.setTextColor(Ui.ink(this));
        if (bold) { t.setTypeface(Ui.display(this)); t.setTextSize(sp + 2); }
        p.addView(t);
        return t;
    }

    Button button(LinearLayout p, String s, View.OnClickListener l) {
        Button b = Ui.outline(this, null, s, l);
        b.setPadding(dp(12), 0, dp(12), 0);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        lp.setMargins(0, dp(4), dp(6), dp(4));
        p.addView(b, lp);
        return b;
    }

    @Override
    protected void onCreate(Bundle b) {
        Ui.theme(this);   // 0.18: motiv podle systému
        super.onCreate(b);
        prefs = getSharedPreferences("supff", MODE_PRIVATE);
        api = Finish.Store.api(prefs);
        ui = new Handler(getMainLooper());
        showList();
        refresh();
        if (api.loggedIn()) new Thread(new Runnable() {
            public void run() {
                try { final List<String[]> h = api.heats(); ui.post(new Runnable() { public void run() { heats.clear(); heats.addAll(h); } }); } catch (Exception ignored) { }
            }
        }).start();
        ui.postDelayed(tick, 1000);
    }

    @Override
    protected void onDestroy() {
        super.onDestroy();
        stopVideo();
        ui.removeCallbacks(tick);
    }

    @Override
    public void onBackPressed() {
        if (open != null) { stopVideo(); open = null; showList(); render(); return; }
        super.onBackPressed();
    }

    /** Průběh nahrávání v seznamu (vlákno nahrávání běží i bez obrazovky). */
    final Runnable tick = new Runnable() {
        public void run() {
            ui.postDelayed(this, 1000);
            if (open == null && uploading) render();
        }
    };

    // ---------- seznam ----------

    void showList() {
        LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setPadding(dp(14), dp(8), dp(14), dp(10));
        LinearLayout page = new LinearLayout(this);
        page.setOrientation(LinearLayout.VERTICAL);
        page.setBackgroundColor(Ui.bg(this));
        page.addView(Ui.header(this, "Záznamy", null, new View.OnClickListener() { public void onClick(View v) { finish(); } }));
        page.addView(root, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1));
        infoV = text(root, "", 13, false);
        statusV = text(root, "", 13, true);
        LinearLayout acts = new LinearLayout(this);
        acts.setOrientation(LinearLayout.HORIZONTAL);
        acts.setGravity(Gravity.CENTER_VERTICAL);
        allBtn = button(acts, "⬆ Nahrát všechna videa", new View.OnClickListener() { public void onClick(View v) { uploadAll(); } });
        wifiOnly = new CheckBox(this);
        wifiOnly.setText("jen přes Wi-Fi");
        wifiOnly.setChecked(prefs.getBoolean("ff_wifi_only", true));
        wifiOnly.setOnCheckedChangeListener(new android.widget.CompoundButton.OnCheckedChangeListener() {
            public void onCheckedChanged(android.widget.CompoundButton c, boolean on) { prefs.edit().putBoolean("ff_wifi_only", on).apply(); }
        });
        acts.addView(wifiOnly);
        root.addView(acts);
        // 0.19: hromadné mazání – výběr záznamů
        LinearLayout sel = new LinearLayout(this);
        sel.setOrientation(LinearLayout.HORIZONTAL);
        sel.setGravity(Gravity.CENTER_VERTICAL);
        selBtn = button(sel, "☐ Vybrat", new View.OnClickListener() { public void onClick(View v) { selecting = !selecting; picked.clear(); render(); } });
        sentBtn = button(sel, "Odeslané", new View.OnClickListener() { public void onClick(View v) {
            picked.clear();
            for (Records.Rec r : recs) if ((r.sent() || !r.jpg.isFile()) && (!r.hasVideo() || r.video())) picked.add(r.uid);
            render();
        } });
        allSelBtn = button(sel, "Vše", new View.OnClickListener() { public void onClick(View v) {
            if (picked.size() == recs.size()) picked.clear(); else for (Records.Rec r : recs) picked.add(r.uid);
            render();
        } });
        delBtn = button(sel, "🗑", new View.OnClickListener() { public void onClick(View v) { deletePicked(); } });
        delBtn.setTextColor(Ui.bad(this));
        root.addView(sel);
        listView = new ScrollView(this);
        listBox = new LinearLayout(this);
        listBox.setOrientation(LinearLayout.VERTICAL);
        listView.addView(listBox);
        root.addView(listView, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1));
        setContentView(page);
    }

    void status(final String s) { ui.post(new Runnable() { public void run() { if (statusV != null) statusV.setText(s); } }); }

    /** Seznam z telefonu, pak stav ze serveru (je pás / video na serveru). */
    void refresh() {
        recs = Records.list(this);
        render();
        if (!api.loggedIn()) return;
        new Thread(new Runnable() {
            public void run() {
                try {
                    Records.refresh(api, RecordsActivity.this, Records.list(RecordsActivity.this));
                    ui.post(new Runnable() { public void run() { recs = Records.list(RecordsActivity.this); if (open == null) render(); } });
                } catch (Api.Err e) {
                    if ("AUTH".equals(e.code)) api.logout();
                    status("Stav na serveru: " + e.getMessage());
                } catch (Exception e) { status("Stav na serveru: " + e.getMessage()); }
            }
        }).start();
    }

    String mb(long b) { return VideoUp.mb(b) + " MB"; }

    String stateLine(Records.Rec r) {
        String strip = !r.jpg.isFile() && r.m.optJSONObject("clip") == null ? (r.sent() ? "Pás ✓" : "Pás –") : r.sent() ? "Pás ✓ odeslán" : "Pás ⚠ neodeslán";
        String video;
        if (!r.hasVideo()) video = "video smazáno";
        else if (r.video()) video = "Video ✓ na serveru";
        else if (uploading && r.uid.equals(upUid)) video = "Video ⬆ " + upPct + " %";
        else if (r.m.optLong("received") > 0) video = "Video ⬆ přerušeno " + (r.m.optLong("received") * 100 / Math.max(1, r.mp4.length())) + " %";
        else video = "Video jen v telefonu";
        String other = !r.race().isEmpty() && api.loggedIn() && !r.race().equals(api.raceId) ? " · jiný závod (" + r.m.optString("race_name") + ")" : "";
        return strip + " · " + video + other;
    }

    boolean selecting;
    final java.util.Set<String> picked = new java.util.HashSet<String>();
    Button selBtn, sentBtn, allSelBtn, delBtn;

    /** Smazat vybrané záznamy (pás, video i údaje v telefonu); na serveru zůstane, co už tam je. */
    void deletePicked() {
        if (picked.isEmpty() || uploading) return;
        int lose = 0; long b = 0;
        for (Records.Rec r : recs) if (picked.contains(r.uid)) { if ((r.hasVideo() && !r.video()) || (!r.sent() && r.jpg.isFile())) lose++; b += Records.bytes(java.util.Collections.singletonList(r)); }
        confirm("Smazat " + picked.size() + " záznamů?", "Uvolní se " + mb(b) + ". "
                + (lose > 0 ? "⚠ " + lose + " z nich má pás nebo video jen v telefonu – smažou se nenávratně. " : "") + "Na serveru zůstane, co už tam je.", "Smazat", new Runnable() {
            public void run() {
                for (String u : picked) Records.delete(RecordsActivity.this, u);
                status("🗑 Smazáno záznamů: " + picked.size());
                picked.clear(); selecting = false;
                refresh();
            }
        });
    }

    void render() {
        if (listBox == null) return;
        selBtn.setText(selecting ? "✕ ZRUŠIT VÝBĚR" : "☐ VYBRAT");
        sentBtn.setVisibility(selecting ? View.VISIBLE : View.GONE);
        allSelBtn.setVisibility(selecting ? View.VISIBLE : View.GONE);
        delBtn.setVisibility(selecting ? View.VISIBLE : View.GONE);
        delBtn.setText("🗑 SMAZAT (" + picked.size() + ")");
        delBtn.setEnabled(!picked.isEmpty());
        long used = Records.bytes(recs);
        int todo = 0;
        for (Records.Rec r : recs) if (r.hasVideo() && !r.video()) todo++;
        infoV.setText(recs.size() + " záznamů · " + mb(used) + " v telefonu · nejvýš " + Records.KEEP + " (mažou se nejdřív ty s videem na serveru)"
                + (api.loggedIn() ? "\nZávod: " + api.raceName : "\nNepřihlášeno – stav na serveru nejde ověřit"));
        allBtn.setEnabled(!uploading && todo > 0 && api.loggedIn());
        allBtn.setText(uploading ? "⬆ Nahrávám…" : "⬆ Nahrát všechna videa (" + todo + ")");
        listBox.removeAllViews();
        if (recs.isEmpty()) { text(listBox, "Zatím žádný záznam. Natáčí se v 📷 Otevřít kameru.", 14, false); return; }
        for (final Records.Rec r : recs) {
            LinearLayout row = new LinearLayout(this);
            row.setOrientation(LinearLayout.HORIZONTAL);
            row.setPadding(0, dp(8), 0, dp(8));
            row.setGravity(Gravity.CENTER_VERTICAL);
            if (selecting) {
                CheckBox cb = new CheckBox(this);
                cb.setChecked(picked.contains(r.uid));
                cb.setClickable(false);
                row.addView(cb);
            }
            ImageView th = new ImageView(this);
            th.setScaleType(ImageView.ScaleType.FIT_XY);
            th.setBackgroundColor(Ui.line(this));
            Bitmap bm = thumb(r.jpg, 240);
            if (bm != null) th.setImageBitmap(bm);
            row.addView(th, new LinearLayout.LayoutParams(dp(96), dp(56)));
            LinearLayout tx = new LinearLayout(this);
            tx.setOrientation(LinearLayout.VERTICAL);
            tx.setPadding(dp(10), 0, 0, 0);
            String hl = r.heatLabel();
            text(tx, hms.format(new Date(r.time)) + " · " + (hl.isEmpty() ? "bez rozjížďky" : hl), 14, true);
            text(tx, detail(r), 12, false).setTextColor(Ui.muted(this));
            TextView st = text(tx, stateLine(r), 12, true);
            st.setTextColor(!r.sent() && r.jpg.isFile() ? Ui.warn(this) : r.video() ? Ui.good(this) : Ui.ink(this));
            row.addView(tx, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
            row.setOnClickListener(new View.OnClickListener() { public void onClick(View v) {
                if (!selecting) { showDetail(r); return; }
                if (!picked.remove(r.uid)) picked.add(r.uid);
                render();
            } });
            row.setOnLongClickListener(new View.OnLongClickListener() { public boolean onLongClick(View v) {   // dlouhé podržení = začít výběr
                if (!selecting) { selecting = true; picked.clear(); }
                picked.add(r.uid);
                render();
                return true;
            } });
            listBox.addView(row);
            View sep = new View(this);
            sep.setBackgroundColor(Ui.line(this));
            listBox.addView(sep, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 1));
        }
    }

    String detail(Records.Rec r) {
        StringBuilder sb = new StringBuilder();
        long st = r.m.optLong("started_at"), en = r.m.optLong("ended_at");
        if (en > st) sb.append(String.format(Locale.US, "%.1f s · ", (en - st) / 1000.0).replace('.', ','));
        if (r.m.optInt("fps") > 0) sb.append(r.m.optInt("fps")).append(" snímků/s · ");
        if (r.m.has("events")) sb.append(r.m.optInt("events")).append(" průjezdů · ");
        sb.append(r.hasVideo() ? mb(r.mp4.length()) : "bez videa");
        if (r.m.length() == 0) sb.append(" · starší záznam (jen video)");
        return sb.toString();
    }

    static Bitmap thumb(File f, int maxW) {
        if (!f.isFile()) return null;
        try {
            BitmapFactory.Options o = new BitmapFactory.Options();
            o.inJustDecodeBounds = true;
            BitmapFactory.decodeFile(f.getAbsolutePath(), o);
            int s = 1;
            while (o.outWidth / (s * 2) >= maxW) s *= 2;
            BitmapFactory.Options o2 = new BitmapFactory.Options();
            o2.inSampleSize = s;
            return BitmapFactory.decodeFile(f.getAbsolutePath(), o2);
        } catch (Throwable e) { return null; }
    }

    // ---------- nahrání všech videí ----------

    void uploadAll() {
        if (uploading || !api.loggedIn()) return;
        if (wifiOnly.isChecked() && VideoUp.metered(this)) { statusV.setText("Telefon není na Wi-Fi – nahrávání čeká (nebo zrušte „jen přes Wi-Fi“)."); return; }
        if (!wifiOnly.isChecked() && VideoUp.metered(this)) {
            long b = 0;
            for (Records.Rec r : recs) if (r.hasVideo() && !r.video()) b += r.mp4.length();
            new AlertDialog.Builder(this).setTitle("Nahrát přes mobilní data?").setMessage("Videa mají dohromady " + mb(b) + ".")
                    .setPositiveButton("Nahrát", new DialogInterface.OnClickListener() { public void onClick(DialogInterface d, int w) { startAll(); } })
                    .setNegativeButton("Zrušit", null).show();
            return;
        }
        startAll();
    }

    void startAll() {
        final List<Records.Rec> todo = new ArrayList<Records.Rec>();
        for (Records.Rec r : recs) if (r.hasVideo() && !r.video() && (r.race().isEmpty() || r.race().equals(api.raceId))) todo.add(r);
        if (todo.isEmpty()) return;
        uploading = true;
        render();
        final File d = Records.dir(this);
        final boolean wifi = wifiOnly.isChecked();
        new Thread(new Runnable() {
            public void run() {
                int ok = 0, bad = 0;
                String last = "";
                for (Records.Rec r : todo) {
                    if (wifi && VideoUp.metered(RecordsActivity.this)) { last = "Wi-Fi se odpojila – zbytek počká."; break; }
                    upUid = r.uid; upPct = 0;
                    try {
                        if (!VideoUp.read(d, r.uid).optBoolean("sent")) {
                            String heat = r.m.isNull("heat") ? null : r.m.optString("heat", null);
                            Records.sendStrip(api, d, r.uid, heat, r.m.optString("heat_name", ""));
                        }
                        VideoUp.upload(api, d, r.uid, new VideoUp.Progress() {
                            public void at(long done, long total) { upPct = (int) (done * 100 / Math.max(1, total)); }
                        });
                        ok++;
                    } catch (Api.Err e) {
                        bad++; last = e.getMessage();
                        if ("AUTH".equals(e.code)) { api.logout(); last = "Přihlášení vypršelo – přihlaste se znovu."; break; }
                    } catch (Exception e) { bad++; last = e.getMessage(); }
                }
                uploading = false; upUid = "";
                status("⬆ Nahráno " + ok + " videí" + (bad > 0 ? ", " + bad + " se nepodařilo (" + last + ") – zkuste znovu, naváže" : "") + (bad == 0 && !last.isEmpty() ? " · " + last : ""));
                ui.post(new Runnable() { public void run() { recs = Records.list(RecordsActivity.this); if (open == null) render(); } });
            }
        }).start();
    }

    // ---------- detail záznamu ----------

    void showDetail(final Records.Rec r) {
        open = r;
        ScrollView sv = new ScrollView(this);
        LinearLayout p = new LinearLayout(this);
        p.setOrientation(LinearLayout.VERTICAL);
        p.setPadding(dp(14), dp(10), dp(14), dp(16));
        sv.addView(p);
        LinearLayout dpage = new LinearLayout(this);
        dpage.setOrientation(LinearLayout.VERTICAL);
        dpage.setBackgroundColor(Ui.bg(this));
        String hl = r.heatLabel();
        dpage.addView(Ui.header(this, hms.format(new Date(r.time)) + (hl.isEmpty() ? "" : " · " + hl), null, new View.OnClickListener() { public void onClick(View v) { onBackPressed(); } }));
        dpage.addView(sv, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1));
        text(p, detail(r), 12, false);
        final TextView st = text(p, stateLine(r), 13, true);
        final TextView msg = text(p, "", 13, false);
        // pás
        Bitmap bm = thumb(r.jpg, 2000);
        if (bm != null) {
            ImageView iv = new ImageView(this);
            iv.setScaleType(ImageView.ScaleType.FIT_XY);
            iv.setImageBitmap(bm);
            p.addView(iv, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(130)));
        }
        // video
        if (r.hasVideo()) {
            vv = new VideoView(this);
            LinearLayout vbox = new LinearLayout(this);
            vbox.setGravity(Gravity.CENTER);
            vbox.setBackgroundColor(Color.BLACK);
            vbox.addView(vv, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT));
            p.addView(vbox, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(300)));
            final SeekBar sb = new SeekBar(this);
            final TextView pos = text(p, "", 12, false);
            p.addView(sb);
            LinearLayout ctl = new LinearLayout(this);
            ctl.setOrientation(LinearLayout.HORIZONTAL);
            final JSONArray vt = r.m.optJSONArray("vt");
            final int fps = Math.max(1, r.m.optInt("fps", 240));
            button(ctl, "|◀", new View.OnClickListener() { public void onClick(View v) { stepFrame(vt, fps, -1); } });
            final Button play = button(ctl, "▶", null);
            button(ctl, "▶", new View.OnClickListener() { public void onClick(View v) { stepFrame(vt, fps, 1); } }).setText("▶|");
            final Button speed = button(ctl, "0,25×", null);
            p.addView(ctl);
            final float[] rate = {0.25f};
            play.setOnClickListener(new View.OnClickListener() {
                public void onClick(View v) {
                    if (mp == null) return;
                    if (vv.isPlaying()) { vv.pause(); play.setText("▶"); return; }
                    vv.start(); setSpeed(rate[0]); play.setText("⏸");
                }
            });
            speed.setOnClickListener(new View.OnClickListener() {
                public void onClick(View v) {
                    rate[0] = rate[0] < 0.5f ? 1f : 0.25f;
                    speed.setText(rate[0] < 0.5f ? "0,25×" : "1×");
                    if (vv.isPlaying()) setSpeed(rate[0]);
                }
            });
            vv.setOnPreparedListener(new MediaPlayer.OnPreparedListener() {
                public void onPrepared(MediaPlayer m) {
                    mp = m;
                    m.setVolume(0, 0);
                    sb.setMax(Math.max(1, vv.getDuration()));
                    seek(0);
                }
            });
            vv.setOnCompletionListener(new MediaPlayer.OnCompletionListener() { public void onCompletion(MediaPlayer m) { play.setText("▶"); } });
            vv.setOnErrorListener(new MediaPlayer.OnErrorListener() { public boolean onError(MediaPlayer m, int a, int b2) { msg.setText("Video nejde přehrát (" + a + "/" + b2 + ")."); return true; } });
            sb.setOnSeekBarChangeListener(new SeekBar.OnSeekBarChangeListener() {
                public void onProgressChanged(SeekBar s, int v, boolean user) { if (user) seek(v); }
                public void onStartTrackingTouch(SeekBar s) { if (vv.isPlaying()) { vv.pause(); play.setText("▶"); } }
                public void onStopTrackingTouch(SeekBar s) { }
            });
            final Runnable pt = new Runnable() {
                public void run() {
                    if (open != r || vv == null) return;
                    try {
                        int c = vv.getCurrentPosition();
                        if (!sb.isPressed()) sb.setProgress(c);
                        long t0 = r.m.optLong("started_at");
                        pos.setText(String.format(Locale.US, "%.3f s", c / 1000.0).replace('.', ',') + (t0 > 0 ? " · " + new SimpleDateFormat("HH:mm:ss.SSS", Locale.US).format(new Date(t0 + c)) : ""));
                    } catch (Throwable ignored) { }
                    ui.postDelayed(this, 100);
                }
            };
            ui.post(pt);
            vv.setVideoPath(r.mp4.getAbsolutePath());
        }
        // odeslání pásu
        if (r.jpg.isFile() && r.m.optJSONObject("clip") != null) {
            text(p, "Rozjížďka pro pás", 14, true).setPadding(0, dp(10), 0, 0);
            final Spinner hs = new Spinner(this);
            final List<String> ids = new ArrayList<String>();
            List<String> names = new ArrayList<String>();
            ids.add(null); names.add("– bez rozjížďky (spárovat v administraci) –");
            String cur = r.m.isNull("heat") ? null : r.m.optString("heat", null);
            int sel = 0;
            for (String[] h : heats) { ids.add(h[0]); names.add(("1".equals(h[2]) ? "✓ " : "") + h[1]); if (h[0].equals(cur)) sel = ids.size() - 1; }
            if (cur != null && sel == 0 && !r.heatLabel().isEmpty()) { ids.add(cur); names.add(r.heatLabel()); sel = ids.size() - 1; }
            hs.setAdapter(new ArrayAdapter<String>(this, android.R.layout.simple_spinner_dropdown_item, names));
            hs.setSelection(sel);
            p.addView(hs);
            button(p, r.sent() ? "📤 Odeslat pás znovu (k vybrané rozjížďce)" : "📤 Odeslat pás", new View.OnClickListener() {
                public void onClick(View v) {
                    final int i = hs.getSelectedItemPosition();
                    final String sid = i >= 0 && i < ids.size() ? ids.get(i) : null;
                    final String lab = i > 0 && i < ids.size() ? hs.getSelectedItem().toString().replace("✓ ", "") : "";
                    msg.setText("Odesílám pás…");
                    new Thread(new Runnable() {
                        public void run() {
                            String m2;
                            try { String h = Records.sendStrip(api, Records.dir(RecordsActivity.this), r.uid, sid, lab); m2 = "✓ Pás odeslán" + (h.isEmpty() ? " – spárujte v administraci" : " k rozjížďce " + h); }
                            catch (Api.Err e) { if ("AUTH".equals(e.code)) api.logout(); m2 = "✗ " + e.getMessage(); }
                            catch (Exception e) { m2 = "✗ " + e.getMessage(); }
                            final String fm = m2;
                            ui.post(new Runnable() { public void run() { r.m = VideoUp.read(Records.dir(RecordsActivity.this), r.uid); msg.setText(fm); st.setText(stateLine(r)); } });
                        }
                    }).start();
                }
            });
        }
        // nahrání videa
        if (r.hasVideo() && !r.video()) button(p, "⬆ Nahrát video (" + mb(r.mp4.length()) + ")", new View.OnClickListener() {
            public void onClick(final View v) {
                Runnable go = new Runnable() {
                    public void run() {
                        v.setEnabled(false);
                        new Thread(new Runnable() {
                            public void run() {
                                String m2;
                                try {
                                    if (!VideoUp.read(Records.dir(RecordsActivity.this), r.uid).optBoolean("sent")) throw new Exception("Nejdřív odešlete pás.");
                                    VideoUp.upload(api, Records.dir(RecordsActivity.this), r.uid, new VideoUp.Progress() {
                                        public void at(final long done, final long total) { ui.post(new Runnable() { public void run() { msg.setText("⬆ Nahrávám video… " + (done * 100 / Math.max(1, total)) + " % (" + mb(done) + " / " + mb(total) + ")"); } }); }
                                    });
                                    m2 = "✓ Video je na serveru.";
                                } catch (Api.Err e) { if ("AUTH".equals(e.code)) api.logout(); m2 = "✗ " + e.getMessage() + " – zkuste znovu (naváže)."; }
                                catch (Exception e) { m2 = "✗ " + e.getMessage() + " – zkuste znovu (naváže)."; }
                                final String fm = m2;
                                ui.post(new Runnable() { public void run() { r.m = VideoUp.read(Records.dir(RecordsActivity.this), r.uid); msg.setText(fm); st.setText(stateLine(r)); v.setEnabled(!r.video()); } });
                            }
                        }).start();
                    }
                };
                if (!api.loggedIn()) { msg.setText("Pro nahrání se přihlaste PINem (úvodní obrazovka)."); return; }
                if (VideoUp.metered(RecordsActivity.this)) confirm("Nahrát video přes mobilní data?", "Video má " + mb(r.mp4.length()) + " a telefon není na Wi-Fi.", "Nahrát", go);
                else go.run();
            }
        });
        // smazání
        Button del = button(p, "🗑 Smazat záznam", new View.OnClickListener() {
            public void onClick(View v) {
                confirm("Smazat záznam?", (r.hasVideo() && !r.video() ? "Video není na serveru – smaže se nenávratně. " : "") + "Na serveru zůstane, co už tam je.", "Smazat", new Runnable() {
                    public void run() { stopVideo(); Records.delete(RecordsActivity.this, r.uid); open = null; showList(); refresh(); }
                });
            }
        });
        del.setTextColor(Ui.bad(this));
        setContentView(dpage);
    }

    void confirm(String title, String text, String yes, final Runnable go) {
        new AlertDialog.Builder(this).setTitle(title).setMessage(text)
                .setPositiveButton(yes, new DialogInterface.OnClickListener() { public void onClick(DialogInterface d, int w) { go.run(); } })
                .setNegativeButton("Zrušit", null).show();
    }

    void setSpeed(float r) {
        if (mp == null || Build.VERSION.SDK_INT < 23) return;
        try { PlaybackParams pp = mp.getPlaybackParams(); mp.setPlaybackParams(pp.setSpeed(r)); } catch (Throwable ignored) { }
    }

    void seek(int ms) {
        if (mp == null) return;
        try {
            // Android 8+: přesně na snímek (seekTo(long, SEEK_CLOSEST = 3)); sestavení proti API 23 → reflexí
            if (Build.VERSION.SDK_INT >= 26) MediaPlayer.class.getMethod("seekTo", long.class, int.class).invoke(mp, (long) ms, 3); else mp.seekTo(ms);
        } catch (Throwable ignored) { }
    }

    /** O snímek vpřed / vzad: podle časů snímků ve videu (vt), jinak podle snímků/s. */
    void stepFrame(JSONArray vt, int fps, int dir) {
        if (mp == null || vv == null) return;
        if (vv.isPlaying()) vv.pause();
        double cur = vv.getCurrentPosition() / 1000.0;
        double to;
        if (vt != null && vt.length() > 1) {
            int best = 0;
            for (int i = 1; i < vt.length(); i++) if (Math.abs(vt.optDouble(i) - cur) < Math.abs(vt.optDouble(best) - cur)) best = i;
            int j = Math.max(0, Math.min(vt.length() - 1, best + dir));
            to = vt.optDouble(j);
        } else to = Math.max(0, cur + dir / (double) fps);
        seek((int) Math.round(to * 1000));
    }

    void stopVideo() {
        try { if (vv != null) vv.stopPlayback(); } catch (Throwable ignored) { }
        vv = null; mp = null;
    }
}
