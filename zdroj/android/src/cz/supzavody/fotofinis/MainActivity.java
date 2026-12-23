package cz.supzavody.fotofinis;

import android.Manifest;
import android.app.Activity;
import android.content.ClipData;
import android.content.ClipboardManager;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.graphics.SurfaceTexture;
import android.graphics.Typeface;
import android.hardware.camera2.CameraAccessException;
import android.hardware.camera2.CameraCaptureSession;
import android.hardware.camera2.CameraCharacteristics;
import android.hardware.camera2.CameraConstrainedHighSpeedCaptureSession;
import android.hardware.camera2.CameraDevice;
import android.hardware.camera2.CameraManager;
import android.hardware.camera2.CaptureRequest;
import android.hardware.camera2.TotalCaptureResult;
import android.hardware.camera2.params.StreamConfigurationMap;
import android.media.MediaCodec;
import android.media.MediaCodecInfo;
import android.media.MediaFormat;
import android.net.Uri;
import android.util.Rational;
import android.widget.CheckBox;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.HandlerThread;
import android.os.SystemClock;
import android.text.InputType;
import android.util.Range;
import android.util.Size;
import android.util.SizeF;
import android.util.TypedValue;
import android.view.Surface;
import android.view.TextureView;
import android.view.View;
import android.view.ViewGroup;
import android.view.WindowManager;
import android.widget.AdapterView;
import android.widget.ArrayAdapter;
import android.widget.Button;
import android.widget.EditText;
import android.widget.ImageView;
import android.graphics.Bitmap;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.Spinner;
import android.widget.TextView;
import android.widget.Toast;

import java.io.ByteArrayOutputStream;
import java.io.InputStream;
import java.lang.reflect.Method;
import java.net.HttpURLConnection;
import java.net.URL;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.Collections;
import java.util.Comparator;
import java.util.LinkedHashSet;
import java.util.List;
import java.util.Locale;
import java.util.Set;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

/**
 * SUP Fotofiniš – krok 1: test telefonu.
 * Zjistí kamery a jejich zpomalené snímání (Camera2 „high speed“), skutečně naměřené snímky/s a čas expozice,
 * zda jde čas snímku převést na čas serveru, a hodiny telefonu proti serveru závodní aplikace (cas.php).
 * Nic neukládá ani neodesílá kromě dotazů na cas.php; výsledek jde sdílet jako text.
 */
public class MainActivity extends Activity {
    static final String VER = "0.18";
    static final int REQ_CAM = 1;

    /** Volba zpomaleného snímání: kamera + rozlišení + snímky/s. */
    static class Opt {
        String id; Size size; int fps, lo; String label;
        public String toString() { return label; }
    }

    SharedPreferences prefs;
    EditText url;
    TextView out, verdictV;
    Spinner spin;
    TextureView tv;
    ImageView stripV;
    TextView stripT;
    Button testBtn, clockBtn;
    CheckBox darker, noEnc, direct, useTv, encOnly, mrRec;
    static volatile int tvFrames;
    final List<Opt> opts = new ArrayList<Opt>();
    String camInfo = "", clockInfo = "", testInfo = "", verdict = "";
    int bestFps = 0, measuredFps = 0;
    boolean busy = false;
    Opt pending;

    @Override
    protected void onCreate(Bundle b) {
        Ui.theme(this);   // 0.18: světlý / tmavý motiv podle systému
        super.onCreate(b);
        prefs = getSharedPreferences("supff", MODE_PRIVATE);
        buildUi();
        scanCameras();
        fin.setOpts(opts);
        handleLink(getIntent());
        render();
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (fin != null) fin.resume();
    }

    @Override
    protected void onNewIntent(Intent i) {
        super.onNewIntent(i);
        setIntent(i);
        handleLink(i);
    }

    int dp(float v) { return (int) TypedValue.applyDimension(TypedValue.COMPLEX_UNIT_DIP, v, getResources().getDisplayMetrics()); }

    TextView text(LinearLayout p, String s, float sp, boolean bold) {
        TextView t = new TextView(this);
        t.setText(s); t.setTextSize(sp); t.setTextColor(Ui.ink(this));
        if (bold) t.setTypeface(Ui.display(this));
        if (bold) t.setTextSize(sp + 2);
        t.setPadding(0, dp(6), 0, dp(6));
        p.addView(t);
        return t;
    }

    Button button(LinearLayout p, String s, View.OnClickListener l) {
        Button bt = Ui.outline(this, p, s, l);
        ((LinearLayout.LayoutParams) bt.getLayoutParams()).setMargins(0, dp(4), 0, dp(4));
        return bt;
    }

    Finish fin;
    LinearLayout testBox;

    void buildUi() {
        // 0.18: černá hlavička jako web, pod ní karty
        LinearLayout page = new LinearLayout(this);
        page.setOrientation(LinearLayout.VERTICAL);
        page.setBackgroundColor(Ui.bg(this));
        page.addView(Ui.header(this, "SUP Fotofiniš", VER, null));
        ScrollView sv = new ScrollView(this);
        page.addView(sv, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1));
        LinearLayout main = new LinearLayout(this);
        main.setOrientation(LinearLayout.VERTICAL);
        main.setPadding(dp(14), 0, dp(14), dp(24));
        sv.addView(main);
        // 0.6: krok 2 – foto finiš; test telefonu (krok 1) je pod tlačítkem
        url = new EditText(this);
        url.setText(prefs.getString("url", ""));
        fin = new Finish(this);
        main.addView(fin.root);
        testBox = new LinearLayout(this);
        testBox.setOrientation(LinearLayout.VERTICAL);
        testBox.setVisibility(View.GONE);
        TextView tl = Ui.text(this, main, "🔧 Test telefonu ›", 14);
        tl.setTextColor(Ui.link(this));
        tl.setPadding(0, dp(18), 0, dp(10));
        tl.setOnClickListener(new View.OnClickListener() {
            public void onClick(View v) { testBox.setVisibility(testBox.getVisibility() == View.GONE ? View.VISIBLE : View.GONE); }
        });
        main.addView(testBox);
        LinearLayout p = testBox;

        text(p, "Test telefonu pro foto finiš", 20, true);
        text(p, "Krok 1: aplikace zjistí, jestli tento telefon umí zpomalené snímání (120 / 240 snímků/s) tak, "
                + "aby šel foto finiš dělat přímo v telefonu a hned ho poslat do závodní aplikace. Nic se neukládá ani neposílá.", 14, false);

        verdictV = text(p, "", 16, true);

        text(p, "Adresa závodní aplikace", 14, true);
        url.setHint("https://… (adresa webu závodů)");
        url.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_URI);
        url.setSingleLine(true);
        url.setText(prefs.getString("url", ""));
        p.addView(url);
        clockBtn = button(p, "⏱ Ověřit hodiny proti serveru", new View.OnClickListener() {
            public void onClick(View v) { clockTest(); }
        });

        text(p, "Zpomalené snímání", 14, true);
        spin = new Spinner(this);
        p.addView(spin);
        testBtn = button(p, "▶ Vyzkoušet (4 s, telefon namiřte na pohyb)", new View.OnClickListener() {
            public void onClick(View v) {
                Object o = spin.getSelectedItem();
                if (o instanceof Opt) startTest((Opt) o);
            }
        });
        darker = new CheckBox(this);
        darker.setText("Kratší expozice (obraz o 2 EV tmavší)");
        p.addView(darker);
        noEnc = new CheckBox(this);
        noEnc.setText("Bez kodéru (jen náhled – pro srovnání)");
        p.addView(noEnc);
        direct = new CheckBox(this);
        direct.setText("Přímé čtení snímků místo kodéru (pokus, Android 10+)");
        p.addView(direct);
        useTv = new CheckBox(this);
        useTv.setText("Náhled přes TextureView místo OpenGL (0.8 – když se kamera zasekne)");
        p.addView(useTv);
        encOnly = new CheckBox(this);
        encOnly.setText("Bez náhledu – jen kodér (0.10)");
        p.addView(encOnly);
        mrRec = new CheckBox(this);
        mrRec.setText("Záznam přes MediaRecorder místo kodéru (0.12 – jako Fotoaparát)");
        p.addView(mrRec);
        tv = new TextureView(this);
        tv.setVisibility(View.GONE);
        p.addView(tv, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(200)));
        stripT = text(p, "", 13, false);
        stripT.setVisibility(View.GONE);
        stripV = new ImageView(this);
        stripV.setScaleType(ImageView.ScaleType.FIT_XY);
        stripV.setVisibility(View.GONE);
        p.addView(stripV, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(220)));

        LinearLayout row = new LinearLayout(this);
        row.setOrientation(LinearLayout.HORIZONTAL);
        Button share = new Button(this); share.setText("Sdílet výsledek"); share.setAllCaps(false);
        share.setOnClickListener(new View.OnClickListener() {
            public void onClick(View v) {
                Intent s = new Intent(Intent.ACTION_SEND);
                s.setType("text/plain");
                s.putExtra(Intent.EXTRA_SUBJECT, "Test telefonu pro foto finiš – " + Build.MANUFACTURER + " " + Build.MODEL);
                s.putExtra(Intent.EXTRA_TEXT, report());
                startActivity(Intent.createChooser(s, "Sdílet výsledek"));
            }
        });
        Button copy = new Button(this); copy.setText("Kopírovat"); copy.setAllCaps(false);
        copy.setOnClickListener(new View.OnClickListener() {
            public void onClick(View v) {
                ClipboardManager cb = (ClipboardManager) getSystemService(Context.CLIPBOARD_SERVICE);
                cb.setPrimaryClip(ClipData.newPlainText("Test telefonu", report()));
                Toast.makeText(MainActivity.this, "Zkopírováno", Toast.LENGTH_SHORT).show();
            }
        });
        LinearLayout.LayoutParams half = new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1);
        row.addView(share, half);
        row.addView(copy, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
        p.addView(row);

        out = new TextView(this);
        out.setTypeface(Typeface.MONOSPACE);
        out.setTextSize(12);
        out.setTextIsSelectable(true);
        out.setTextColor(Ui.muted(this)); out.setTypeface(Ui.mono(this));
        out.setPadding(0, dp(10), 0, 0);
        p.addView(out);
        setContentView(page);
    }

    /** Odkaz z webu závodů: supfotofinis://nastav?u=https://… – uloží adresu a ověří hodiny. */
    void handleLink(Intent i) {
        if (i == null) return;
        Uri d = i.getData();
        if (d == null || !"supfotofinis".equals(d.getScheme())) return;
        String u = d.getQueryParameter("u");
        if (u == null || !(u.startsWith("https://") || u.startsWith("http://"))) return;
        url.setText(u);
        prefs.edit().putString("url", u).apply();
        fin.api.base = u; fin.api.save();
        Toast.makeText(this, "Propojeno se závodní aplikací", Toast.LENGTH_SHORT).show();
        clockTest();
    }

    static String hwLevel(Integer l) {
        if (l == null) return "?";
        switch (l) {
            case 0: return "LIMITED";
            case 1: return "FULL";
            case 2: return "LEGACY";
            case 3: return "LEVEL_3";
            case 4: return "EXTERNAL";
            default: return String.valueOf(l);
        }
    }

    static boolean has(int[] a, int v) {
        if (a == null) return false;
        for (int x : a) if (x == v) return true;
        return false;
    }

    /** Popis kamer: přední/zadní, ohnisko (ekvivalent 35 mm), úroveň Camera2, zpomalené snímání, běžné max. snímky/s. */
    void scanCameras() {
        StringBuilder sb = new StringBuilder();
        CameraManager cm = (CameraManager) getSystemService(CAMERA_SERVICE);
        opts.clear(); bestFps = 0;
        try {
            String[] ids = cm.getCameraIdList();
            Set<String> seen = new LinkedHashSet<String>(Arrays.asList(ids));
            for (String id : ids) describe(cm, id, "", sb);
            // fyzické objektivy logické kamery (Android 9+)
            for (String id : ids) {
                try {
                    CameraCharacteristics c = cm.getCameraCharacteristics(id);
                    Method m = CameraCharacteristics.class.getMethod("getPhysicalCameraIds");
                    @SuppressWarnings("unchecked") Set<String> ph = (Set<String>) m.invoke(c);
                    for (String p : ph) if (seen.add(p)) describe(cm, p, " (objektiv kamery " + id + ")", sb);
                } catch (Throwable ignored) { }
            }
            // skryté kamery (některé telefony je nevypisují, ale dají se otevřít)
            for (int i = 0; i < 16; i++) {
                String id = String.valueOf(i);
                if (seen.contains(id)) continue;
                try { cm.getCameraCharacteristics(id); seen.add(id); describe(cm, id, " (skrytá)", sb); } catch (Throwable ignored) { }
            }
        } catch (Throwable e) {
            sb.append("Kamery nejde zjistit: ").append(e).append('\n');
        }
        Collections.sort(opts, new Comparator<Opt>() {
            public int compare(Opt a, Opt b) {
                if (a.fps != b.fps) return b.fps - a.fps;
                return Math.abs(a.size.getHeight() - 720) - Math.abs(b.size.getHeight() - 720);
            }
        });
        camInfo = sb.toString();
        ArrayAdapter<Opt> ad = new ArrayAdapter<Opt>(this, android.R.layout.simple_spinner_item, opts);
        ad.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spin.setAdapter(ad);
        testBtn.setEnabled(!opts.isEmpty());
        if (opts.isEmpty()) testBtn.setText("Zpomalené snímání tento telefon aplikacím nenabízí");
    }

    void describe(CameraManager cm, String id, String note, StringBuilder sb) {
        try {
            CameraCharacteristics c = cm.getCameraCharacteristics(id);
            Integer f = c.get(CameraCharacteristics.LENS_FACING);
            String face = f == null ? "?" : f == CameraCharacteristics.LENS_FACING_BACK ? "zadní" : f == CameraCharacteristics.LENS_FACING_FRONT ? "přední" : "externí";
            float[] fl = c.get(CameraCharacteristics.LENS_INFO_AVAILABLE_FOCAL_LENGTHS);
            SizeF ps = c.get(CameraCharacteristics.SENSOR_INFO_PHYSICAL_SIZE);
            String lens = "";
            if (fl != null && fl.length > 0 && ps != null) {
                double diag = Math.hypot(ps.getWidth(), ps.getHeight());
                double eq = fl[0] * 43.27 / diag;
                double fov = 2 * Math.toDegrees(Math.atan(ps.getWidth() / (2 * fl[0])));
                lens = String.format(Locale.US, ", %.0f mm ekv., záběr %.0f°", eq, fov);
            }
            int[] caps = c.get(CameraCharacteristics.REQUEST_AVAILABLE_CAPABILITIES);
            Integer ts = c.get(CameraCharacteristics.SENSOR_INFO_TIMESTAMP_SOURCE);
            sb.append("Kamera ").append(id).append(note).append(": ").append(face).append(lens).append('\n');
            sb.append("  Camera2 ").append(hwLevel(c.get(CameraCharacteristics.INFO_SUPPORTED_HARDWARE_LEVEL)));
            sb.append(", čas snímku ").append(ts != null && ts == 1 ? "REALTIME ✓" : "UNKNOWN");
            sb.append(has(caps, 1) ? ", ruční expozice ✓" : ", ruční expozice ✗").append('\n');
            String sk = HsSession.sessionKeys(c);
            if (!sk.isEmpty()) sb.append("  session parametry: ").append(sk).append('\n');
            Range<Long> ex = c.get(CameraCharacteristics.SENSOR_INFO_EXPOSURE_TIME_RANGE);
            if (ex != null) sb.append(String.format(Locale.US, "  nejkratší expozice 1/%.0f s%n", 1e9 / Math.max(1, ex.getLower())));
            StreamConfigurationMap map = c.get(CameraCharacteristics.SCALER_STREAM_CONFIGURATION_MAP);
            if (map == null) return;
            // běžné snímání: nejvyšší snímky/s pro 1080p / 720p náhled
            Range<Integer>[] ae = c.get(CameraCharacteristics.CONTROL_AE_AVAILABLE_TARGET_FPS_RANGES);
            int aeMax = 0;
            if (ae != null) for (Range<Integer> r : ae) aeMax = Math.max(aeMax, r.getUpper());
            sb.append("  běžně nejvýš ").append(aeMax).append(" snímků/s");
            Size[] outs = map.getOutputSizes(SurfaceTexture.class);
            if (outs != null) for (Size s : outs) if (s.getWidth() == 1920 && s.getHeight() == 1080) {
                long d = map.getOutputMinFrameDuration(SurfaceTexture.class, s);
                if (d > 0) sb.append(String.format(Locale.US, " (1080p až %.0f)", 1e9 / d));
            }
            sb.append('\n');
            if (!has(caps, 9)) { sb.append("  zpomalené snímání: ✗\n"); return; }
            Size[] hs = map.getHighSpeedVideoSizes();
            StringBuilder hsb = new StringBuilder();
            for (Size s : hs) {
                int fixedMax = 0, anyMax = 0;
                for (Range<Integer> r : map.getHighSpeedVideoFpsRangesFor(s)) {
                    anyMax = Math.max(anyMax, r.getUpper());
                    if (r.getLower().equals(r.getUpper())) fixedMax = Math.max(fixedMax, r.getUpper());
                }
                hsb.append("\n    ").append(s.getWidth()).append('×').append(s.getHeight()).append(':');
                for (Range<Integer> r : map.getHighSpeedVideoFpsRangesFor(s))
                    hsb.append(' ').append(r.getLower().equals(r.getUpper()) ? String.valueOf(r.getUpper()) : r.getLower() + "–" + r.getUpper());
                for (Range<Integer> r : map.getHighSpeedVideoFpsRangesFor(s)) {
                    // pevný rozsah (záznam); nejvyšší hodnota bez pevného rozsahu jde zkusit jako proměnný
                    boolean fixed = r.getLower().equals(r.getUpper());
                    if (r.getUpper() < 120 || (!fixed && (r.getUpper() < anyMax || fixedMax >= anyMax))) continue;
                    Opt o = new Opt();
                    o.id = id; o.size = s; o.fps = r.getUpper(); o.lo = r.getLower();
                    o.label = "Kamera " + id + " (" + face + ") · " + s.getWidth() + "×" + s.getHeight() + " · " + o.fps + " snímků/s" + (fixed ? "" : " (proměnné " + o.lo + "–" + o.fps + ")");
                    boolean dup = false;
                    for (Opt q : opts) if (q.label.equals(o.label)) dup = true;
                    if (!dup) opts.add(o);
                    if (f != null && f == CameraCharacteristics.LENS_FACING_BACK) bestFps = Math.max(bestFps, o.fps);
                }
            }
            sb.append("  zpomalené snímání ✓ (rozlišení: snímky/s)").append(hsb).append('\n');
        } catch (Throwable e) {
            sb.append("Kamera ").append(id).append(note).append(": nejde přečíst (").append(e.getClass().getSimpleName()).append(")\n");
        }
    }

    // ---------- hodiny proti serveru ----------

    static String base(String in) throws Exception {
        String s = in.trim();
        if (!s.startsWith("http")) s = "https://" + s;
        URL u = new URL(s);
        String path = u.getPath();
        if (path.endsWith(".php") || path.endsWith("/administrace") || path.endsWith("/administrace/")) {
            path = path.substring(0, path.lastIndexOf('/', path.endsWith("/") ? path.length() - 2 : path.length() - 1));
        }
        if (path.endsWith("/")) path = path.substring(0, path.length() - 1);
        return u.getProtocol() + "://" + u.getAuthority() + path;
    }

    void clockTest() {
        final String in = url.getText().toString();
        if (in.trim().isEmpty()) { Toast.makeText(this, "Zadejte adresu závodní aplikace", Toast.LENGTH_SHORT).show(); return; }
        prefs.edit().putString("url", in.trim()).apply();
        clockBtn.setEnabled(false);
        clockInfo = "Hodiny: měřím…\n"; render();
        new Thread(new Runnable() {
            public void run() {
                String res;
                try {
                    String b = base(in);
                    Pattern pt = Pattern.compile("\"t\"\\s*:\\s*(\\d+)");
                    List<double[]> sm = new ArrayList<double[]>();   // {rtt ms, offset ms}
                    for (int i = 0; i < 13; i++) {
                        long t0 = SystemClock.elapsedRealtimeNanos();
                        long w0 = System.currentTimeMillis();
                        HttpURLConnection c = (HttpURLConnection) new URL(b + "/cas.php?r=" + i).openConnection();
                        c.setConnectTimeout(5000); c.setReadTimeout(5000); c.setUseCaches(false);
                        int code = c.getResponseCode();
                        InputStream is = code < 400 ? c.getInputStream() : c.getErrorStream();
                        ByteArrayOutputStream bo = new ByteArrayOutputStream();
                        byte[] buf = new byte[1024]; int n;
                        while (is != null && (n = is.read(buf)) > 0) bo.write(buf, 0, n);
                        long t1 = SystemClock.elapsedRealtimeNanos();
                        String body = bo.toString("UTF-8");
                        Matcher m = pt.matcher(body);
                        if (code != 200 || !m.find()) throw new Exception("server neodpověděl časem (HTTP " + code + ") – je adresa správně a je na serveru verze 2.9.20 nebo novější?");
                        if (i == 0) continue;   // první dotaz navazuje spojení
                        double rtt = (t1 - t0) / 1e6;
                        double off = Long.parseLong(m.group(1)) - (w0 + rtt / 2);
                        sm.add(new double[]{rtt, off});
                        Thread.sleep(120);
                    }
                    Collections.sort(sm, new Comparator<double[]>() {
                        public int compare(double[] a, double[] b2) { return Double.compare(a[0], b2[0]); }
                    });
                    int k = Math.max(3, sm.size() / 3);
                    double[] offs = new double[k];
                    for (int i = 0; i < k; i++) offs[i] = sm.get(i)[1];
                    Arrays.sort(offs);
                    double off = offs[k / 2], err = sm.get(0)[0] / 2;
                    res = String.format(Locale.US, "Hodiny: server %s odpovídá ✓%n  telefon jde proti serveru o %+.0f ms (přesnost ±%.0f ms, odezva %.0f–%.0f ms)%n",
                            b, -off, err, sm.get(0)[0], sm.get(sm.size() - 1)[0]);
                    if (err > 50) res += "  ⚠ pomalé spojení – přesnost horší než ±50 ms, zkuste Wi-Fi nebo lepší signál\n";
                } catch (Throwable e) {
                    res = "Hodiny: ✗ " + (e.getMessage() != null ? e.getMessage() : e.toString()) + "\n";
                }
                final String r = res;
                runOnUiThread(new Runnable() {
                    public void run() { clockInfo = r; clockBtn.setEnabled(true); render(); }
                });
            }
        }).start();
    }

    // ---------- zkouška zpomaleného snímání ----------

    void startTest(Opt o) {
        if (busy) return;
        if (checkSelfPermission(Manifest.permission.CAMERA) != PackageManager.PERMISSION_GRANTED) {
            pending = o;
            requestPermissions(new String[]{Manifest.permission.CAMERA}, REQ_CAM);
            return;
        }
        busy = true;
        testBtn.setEnabled(false);
        testInfo = "Zkouška: " + o.label + " – snímám…\n"; render();
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);
        stripV.setVisibility(View.GONE); stripT.setVisibility(View.GONE);
        tvFrames = 0;
        if (useTv.isChecked()) {   // 0.8: náhled do TextureView – počkat, až bude jeho plocha
            final Opt fo = o;
            tv.setVisibility(View.VISIBLE);
            int w = getResources().getDisplayMetrics().widthPixels - dp(32);
            tv.setLayoutParams(new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, w * 9 / 16));
            TextureView.SurfaceTextureListener l = new TextureView.SurfaceTextureListener() {
                public void onSurfaceTextureAvailable(SurfaceTexture st, int a, int b) { openCam(fo); }
                public void onSurfaceTextureSizeChanged(SurfaceTexture st, int a, int b) { }
                public boolean onSurfaceTextureDestroyed(SurfaceTexture st) { return true; }
                public void onSurfaceTextureUpdated(SurfaceTexture st) { tvFrames++; }
            };
            tv.setSurfaceTextureListener(l);
            if (tv.isAvailable()) openCam(o);
            return;
        }
        tv.setVisibility(View.GONE);
        openCam(o);
    }

    @Override
    public void onRequestPermissionsResult(int req, String[] perms, int[] res) {
        if (req == Finish.REQ_CAM) {
            if (res.length > 0 && res[0] == PackageManager.PERMISSION_GRANTED) fin.open();
            else Toast.makeText(this, "Bez povolení kamery foto finiš nejde", Toast.LENGTH_LONG).show();
            return;
        }
        if (req == REQ_CAM && res.length > 0 && res[0] == PackageManager.PERMISSION_GRANTED && pending != null) {
            Opt o = pending; pending = null; startTest(o);
        } else if (req == REQ_CAM) {
            Toast.makeText(this, "Bez povolení kamery zkouška nejde", Toast.LENGTH_LONG).show();
        }
    }

    void finishTest(final String msg) {
        runOnUiThread(new Runnable() {
            public void run() {
                testInfo = msg; busy = false; testBtn.setEnabled(true);
                if (fin != null) fin.showMeas();
                getWindow().clearFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);
                render();
            }
        });
    }

    /**
     * 0.2: kodér H.264 jako druhý výstup – bez záznamového výstupu telefon smí zpomalené snímání pustit jen jako náhled (Xiaomi: 60 snímků/s).
     * Zakódované snímky se jen počítají a zahazují. enc[0] = počet snímků, enc[1] = bajty.
     */
    MediaCodec encoder(Opt o, final Run r, Handler h) throws Exception {
        final long[] enc = r.enc; final List<Long> pts = r.pts; StringBuilder note = r.note;
        MediaCodec mc = MediaCodec.createEncoderByType("video/avc");
        mc.setCallback(new MediaCodec.Callback() {
            public void onInputBufferAvailable(MediaCodec c, int i) { }
            public void onOutputBufferAvailable(MediaCodec c, int i, MediaCodec.BufferInfo bi) {
                if ((bi.flags & MediaCodec.BUFFER_FLAG_CODEC_CONFIG) == 0 && bi.size > 0) { enc[0]++; enc[1] += bi.size; pts.add(bi.presentationTimeUs * 1000); }
                // 0.5: zakódovaná data pro dekódování po zkoušce (každý snímek do pásu)
                if (bi.size > 0 && enc[1] < 150_000_000L) {
                    try {
                        java.nio.ByteBuffer b = c.getOutputBuffer(i);
                        byte[] d = new byte[bi.size];
                        b.position(bi.offset); b.get(d);
                        r.units.add(new Object[]{d, bi.presentationTimeUs, bi.flags});
                    } catch (Throwable ignored) { }
                }
                try { c.releaseOutputBuffer(i, false); } catch (Throwable ignored) { }
            }
            public void onError(MediaCodec c, MediaCodec.CodecException e) { enc[2]++; }
            public void onOutputFormatChanged(MediaCodec c, MediaFormat f) { r.outFmt = f; }
        }, h);
        int w = o.size.getWidth(), hh = o.size.getHeight();
        int[][] tries = {{o.fps, o.fps}, {o.fps, 0}, {30, o.fps}};   // {snímky/s, provozní rychlost (0 = nenastavit)}
        Exception last = null;
        for (int[] t : tries) {
            try {
                MediaFormat f = MediaFormat.createVideoFormat("video/avc", w, hh);
                f.setInteger(MediaFormat.KEY_COLOR_FORMAT, MediaCodecInfo.CodecCapabilities.COLOR_FormatSurface);
                f.setInteger(MediaFormat.KEY_BIT_RATE, (int) Math.min(80_000_000L, (long) w * hh * o.fps / 8));
                f.setInteger(MediaFormat.KEY_FRAME_RATE, t[0]);
                f.setInteger(MediaFormat.KEY_I_FRAME_INTERVAL, 1);
                f.setInteger("priority", 0);
                if (t[1] > 0) f.setInteger(MediaFormat.KEY_OPERATING_RATE, t[1]);
                mc.configure(f, null, null, MediaCodec.CONFIGURE_FLAG_ENCODE);
                note.append(String.format(Locale.US, "  kodér %s: H.264 %d×%d, %d snímků/s%s%n", mc.getName(), w, hh, t[0], t[1] > 0 ? ", provozně " + t[1] : ""));
                return mc;
            } catch (Exception e) { last = e; try { mc.reset(); } catch (Throwable ignored) { } }
        }
        mc.release();
        throw new Exception("kodér H.264 " + w + "×" + hh + " nejde nastavit: " + last);
    }

    /** 0.3: průběh zkoušky – fáze a počty pro výpis během snímání i při zaseknutí. */
    static class Run {
        volatile String stage = "otevírám kameru";
        volatile boolean done;
        volatile int failed;   // snímky, které kamera ohlásila jako nezdařené
        final long[] enc = new long[3];   // snímky z kodéru, bajty, chyby
        final List<long[]> fr = Collections.synchronizedList(new ArrayList<long[]>());   // {čas snímku ns, expozice ns, elapsedRealtime ns, nanoTime ns}
        final StringBuilder note = new StringBuilder();
        final List<Long> pts = Collections.synchronizedList(new ArrayList<Long>());   // časy snímků z kodéru (ns)
        GlStrip gl, dec;
        android.media.MediaRecorder mr;
        String mrFile;
        DirectStrip dir;
        final List<Object[]> units = Collections.synchronizedList(new ArrayList<Object[]>());   // {data, pts µs, flags}
        volatile MediaFormat outFmt;
        volatile long limit = 12000;   // pojistka (ms od začátku)
        CameraDevice cd; CameraCaptureSession sess; MediaCodec mc; Surface es;
        HandlerThread ht, ct;
    }

    String progress(Opt o, Run r) {
        return "Zkouška: " + o.label + " – " + r.stage + " (snímků " + r.fr.size() + (r.gl != null ? ", do aplikace " + r.gl.frames : useTv.isChecked() ? ", náhled " + tvFrames : "") + (r.dir != null ? ", přímo " + r.dir.frames : "") + (r.dec != null ? ", dekódováno " + r.dec.frames + " z " + r.units.size() : "") + (r.mc != null ? ", kodér " + r.enc[0] : "") + (r.failed > 0 ? ", nezdařených " + r.failed : "") + ")\n";
    }

    /** Úklid mimo vlákna kamery a kodéru (stop() kodéru čeká na jeho vlákno – na stejném vlákně by se zasekl). */
    void cleanup(final Run r) {
        new Thread(new Runnable() {
            public void run() {
                try { if (r.sess != null) r.sess.close(); } catch (Throwable ignored) { }
                try { if (r.cd != null) r.cd.close(); } catch (Throwable ignored) { }
                if (r.gl != null) r.gl.release();
                if (r.dec != null) r.dec.release();
                if (r.dir != null) r.dir.release();
                try { if (r.mc != null) r.mc.stop(); } catch (Throwable ignored) { }
                try { if (r.mc != null) r.mc.release(); } catch (Throwable ignored) { }
                try { if (r.es != null) r.es.release(); } catch (Throwable ignored) { }
                if (r.ht != null) r.ht.quitSafely();
                if (r.ct != null) r.ct.quitSafely();
            }
        }).start();
    }

    void end(Opt o, Run r, String msg) {
        synchronized (r) { if (r.done) return; r.done = true; }
        finishTest(msg);
        cleanup(r);
    }

    void openCam(final Opt o) {
        final Run r = new Run();
        r.ht = new HandlerThread("kamera"); r.ht.start();
        r.ct = new HandlerThread("koder"); r.ct.start();
        final Handler h = new Handler(r.ht.getLooper()), hc = new Handler(r.ct.getLooper());
        final Handler ui = new Handler(getMainLooper());
        final CameraManager cm = (CameraManager) getSystemService(CAMERA_SERVICE);
        Integer tsSrc = null;
        try { tsSrc = cm.getCameraCharacteristics(o.id).get(CameraCharacteristics.SENSOR_INFO_TIMESTAMP_SOURCE); } catch (Throwable ignored) { }
        final boolean realtime = tsSrc != null && tsSrc == 1;
        final boolean useDir = direct.isChecked(), useEnc = !noEnc.isChecked() && !useDir, dark = darker.isChecked();
        // průběh na obrazovce + pojistka proti zaseknutí (12 s)
        final long t0 = SystemClock.elapsedRealtime();
        ui.post(new Runnable() {
            public void run() {
                if (r.done) return;
                if (SystemClock.elapsedRealtime() - t0 > r.limit) {
                    end(o, r, "Zkouška: ✗ " + o.label + " – zasekla se ve fázi „" + r.stage + "“ (snímků " + r.fr.size()
                            + (r.mc != null ? ", kodér " + r.enc[0] + (r.enc[2] > 0 ? ", chyba kodéru" : "") : "") + ")\n" + r.note
                            + (useEnc ? "  → zkuste znovu se zaškrtnutým „Bez kodéru“ nebo menší rozlišení\n" : ""));
                    return;
                }
                testInfo = progress(o, r); render();
                ui.postDelayed(this, 400);
            }
        });
        try {
            cm.openCamera(o.id, new CameraDevice.StateCallback() {
                @Override
                public void onOpened(final CameraDevice cd) {
                    r.cd = cd;
                    try {
                        r.stage = "připravuji OpenGL";
                        final Surface s;
                        if (useTv.isChecked() && tv.isAvailable()) {
                            SurfaceTexture tst = tv.getSurfaceTexture();
                            tst.setDefaultBufferSize(o.size.getWidth(), o.size.getHeight());
                            s = new Surface(tst);
                            r.note.append("  náhled přes TextureView\n");
                        } else {
                            r.gl = new GlStrip(o.size.getWidth(), o.size.getHeight(), 5);
                            s = r.gl.start();
                        }
                        if (useEnc && mrRec.isChecked()) {   // 0.12: MediaRecorder (standardní cesta zpomaleného videa)
                            r.stage = "nastavuji MediaRecorder";
                            try {
                                r.mrFile = new java.io.File(getCacheDir(), "test-mr.mp4").getAbsolutePath();
                                android.media.MediaRecorder mr = new android.media.MediaRecorder();
                                mr.setVideoSource(android.media.MediaRecorder.VideoSource.SURFACE);
                                mr.setOutputFormat(android.media.MediaRecorder.OutputFormat.MPEG_4);
                                mr.setOutputFile(r.mrFile);
                                mr.setVideoEncodingBitRate((int) Math.min(50_000_000L, (long) o.size.getWidth() * o.size.getHeight() * o.fps / 9));
                                mr.setVideoFrameRate(o.fps);
                                mr.setVideoSize(o.size.getWidth(), o.size.getHeight());
                                mr.setVideoEncoder(android.media.MediaRecorder.VideoEncoder.H264);
                                mr.prepare();
                                r.mr = mr; r.es = mr.getSurface();
                                r.note.append("  záznam přes MediaRecorder\n");
                            } catch (Throwable e) {
                                r.note.append("  ⚠ MediaRecorder nejde (").append(e.getMessage()).append(") – jen náhled\n");
                                if (r.mr != null) try { r.mr.release(); } catch (Throwable ignored) { }
                                r.mr = null; r.es = null;
                            }
                        } else if (useEnc) {
                            r.stage = "nastavuji kodér";
                            try { r.mc = encoder(o, r, hc); r.es = r.mc.createInputSurface(); r.mc.start(); }
                            catch (Throwable e) {
                                r.note.append("  ⚠ bez kodéru (").append(e.getMessage()).append(") – jen náhled\n");
                                if (r.mc != null) try { r.mc.release(); } catch (Throwable ignored) { }
                                r.mc = null; r.es = null;
                            }
                        } else if (useDir) {
                            r.stage = "nastavuji přímé čtení";
                            try { r.dir = new DirectStrip(o.size.getWidth(), o.size.getHeight(), 5); r.es = r.dir.start(); r.note.append("  přímé čtení snímků (ImageReader YUV, použití jako kodér)\n"); }
                            catch (Throwable e) { r.note.append("  ⚠ přímé čtení nejde (").append(e.getMessage()).append(") – jen náhled\n"); r.dir = null; r.es = null; }
                        } else r.note.append("  bez kodéru (jen náhled)\n");
                        final Surface es = r.es;
                        r.stage = "nastavuji zpomalené snímání";
                        final boolean eo = encOnly.isChecked() && es != null;
                        if (eo) r.note.append("  bez náhledu – jen kodér\n");
                        boolean spar = HsSession.create(cd, eo ? Arrays.asList(es) : es != null ? Arrays.asList(s, es) : Arrays.asList(s), o.lo, o.fps, new CameraCaptureSession.StateCallback() {
                            @Override
                            public void onConfigured(CameraCaptureSession cs) {
                                r.sess = cs;
                                try {
                                    CaptureRequest.Builder b = cd.createCaptureRequest(CameraDevice.TEMPLATE_RECORD);
                                    if (!eo) b.addTarget(s);
                                    if (es != null) b.addTarget(es);
                                    b.set(CaptureRequest.CONTROL_AE_TARGET_FPS_RANGE, new Range<Integer>(o.lo, o.fps));
                                    if (dark) {
                                        CameraCharacteristics cc = cm.getCameraCharacteristics(o.id);
                                        Range<Integer> cr = cc.get(CameraCharacteristics.CONTROL_AE_COMPENSATION_RANGE);
                                        Rational st2 = cc.get(CameraCharacteristics.CONTROL_AE_COMPENSATION_STEP);
                                        if (cr != null && st2 != null && st2.floatValue() > 0) {
                                            int ev = Math.max(cr.getLower(), Math.round(-2f / st2.floatValue()));
                                            b.set(CaptureRequest.CONTROL_AE_EXPOSURE_COMPENSATION, ev);
                                            r.note.append(String.format(Locale.US, "  kompenzace expozice %.1f EV%n", ev * st2.floatValue()));
                                        }
                                    }
                                    List<CaptureRequest> list = ((CameraConstrainedHighSpeedCaptureSession) cs).createHighSpeedRequestList(b.build());
                                    r.note.append("  dávka ").append(list.size()).append(" požadavků\n");
                                    r.stage = "spouštím snímání";
                                    cs.setRepeatingBurst(list, new CameraCaptureSession.CaptureCallback() {
                                        @Override
                                        public void onCaptureCompleted(CameraCaptureSession x, CaptureRequest rq, TotalCaptureResult res) {
                                            Long t = res.get(android.hardware.camera2.CaptureResult.SENSOR_TIMESTAMP);
                                            Long e = res.get(android.hardware.camera2.CaptureResult.SENSOR_EXPOSURE_TIME);
                                            if (t != null) r.fr.add(new long[]{t, e == null ? -1 : e, SystemClock.elapsedRealtimeNanos(), System.nanoTime()});
                                        }

                                        @Override
                                        public void onCaptureFailed(CameraCaptureSession x, CaptureRequest rq, android.hardware.camera2.CaptureFailure f) { r.failed++; }
                                    }, h);
                                    if (r.mr != null) r.mr.start();
                                    r.stage = "snímám";
                                    ui.postDelayed(new Runnable() {
                                        public void run() {
                                            if (r.done) return;
                                            r.limit = 120000;
                                            r.stage = "ukončuji snímání";
                                            new Thread(new Runnable() { public void run() { afterCapture(o, r, realtime, ui); } }).start();
                                        }
                                    }, 4500);
                                } catch (Throwable e) {
                                    end(o, r, "Zkouška: ✗ " + o.label + " – snímání nejde spustit: " + e + "\n" + r.note);
                                }
                            }

                            @Override
                            public void onConfigureFailed(CameraCaptureSession cs) {
                                end(o, r, "Zkouška: ✗ " + o.label + " – telefon zpomalené snímání odmítl spustit" + (r.dir != null ? " s přímým čtením" : es != null ? " s kodérem" : "") + "\n" + r.note);
                            }
                        }, h);
                        r.note.append(spar ? "  snímání se session parametry (Android 9+)\n" : "  snímání bez session parametrů\n");
                    } catch (Throwable e) {
                        end(o, r, "Zkouška: ✗ " + o.label + " – " + e + "\n" + r.note);
                    }
                }

                @Override
                public void onDisconnected(CameraDevice cd) { r.cd = cd; end(o, r, "Zkouška: ✗ kamera se odpojila (ve fázi „" + r.stage + "“)\n" + r.note); }

                @Override
                public void onError(CameraDevice cd, int err) {
                    r.cd = cd;
                    end(o, r, "Zkouška: ✗ chyba kamery " + err + " ve fázi „" + r.stage + "“ – nepoužívá ji jiná aplikace?\n" + r.note);
                }
            }, h);
        } catch (CameraAccessException | SecurityException e) {
            end(o, r, "Zkouška: ✗ " + e + "\n");
        }
    }

    /** 0.5: po snímání – zastavit kameru a kodér, vyhodnotit, zakódované video dekódovat po snímcích do pásu. */
    void afterCapture(Opt o, final Run r, boolean realtime, Handler ui) {
        try { if (r.sess != null) r.sess.stopRepeating(); } catch (Throwable ignored) { }
        try { Thread.sleep(300); } catch (InterruptedException ignored) { }
        try { if (r.sess != null) r.sess.close(); } catch (Throwable ignored) { }
        try { if (r.cd != null) r.cd.close(); } catch (Throwable ignored) { }
        try { if (r.mc != null) r.mc.stop(); } catch (Throwable ignored) { }
        String mrErr = null;
        if (r.mr != null) { try { r.mr.stop(); } catch (Throwable e) { mrErr = e.toString(); } try { r.mr.release(); } catch (Throwable ignored) { } }
        if (r.gl != null) r.gl.stop = true;
        if (r.dir != null) r.dir.stop = true;
        String msg;
        try { msg = evaluate(o, r.fr, realtime); } catch (Throwable e) { msg = "Zkouška: " + o.label + "\n  ✗ vyhodnocení: " + e + "\n"; }
        msg += r.note;
        if (r.failed > 0) msg += "  ⚠ kamera ohlásila " + r.failed + " nezdařených snímků\n";
        if (r.mc != null) msg += String.format(Locale.US, "  kodér zpracoval %d snímků (%.1f Mb/s)%s%n", r.enc[0], r.enc[1] * 8 / 4.5e6, r.enc[2] > 0 ? " ⚠ chyba kodéru" : "");
        int best = 0;
        if (r.gl == null && tvFrames > 0) msg += "  náhled (TextureView) obnoven " + tvFrames + "× (za 4,5 s)\n";
        if (r.gl != null) { long[] g = r.gl.times(); double[] q = rate(g); best = Math.max(best, (int) Math.round(q[0])); msg += rateLine("náhled do aplikace (OpenGL)", g.length, q) + (r.gl.err != null ? "  ⚠ OpenGL: " + r.gl.err + "\n" : ""); }
        if (r.dir != null) { long[] g = r.dir.times(); double[] q = rate(g); best = Math.max(best, (int) Math.round(q[0])); msg += rateLine("přímo (ImageReader)", g.length, q) + (r.dir.err != null ? "  ⚠ přímé čtení: " + r.dir.err + "\n" : ""); }
        synchronized (r.pts) {
            long[] e = new long[r.pts.size()];
            for (int i = 0; i < e.length; i++) e[i] = r.pts.get(i);
            Arrays.sort(e);
            if (e.length > 0) { double[] q = rate(e); best = Math.max(best, (int) Math.round(q[0])); msg += rateLine("z kodéru", e.length, q); }
        }
        Bitmap bm = null; String what = "";
        if (r.mr != null) {   // 0.12: snímky v souboru z MediaRecorderu (časy od začátku souboru) + pás z něj
            if (mrErr != null) msg += "  ⚠ MediaRecorder: " + mrErr + "\n";
            try {
                android.media.MediaExtractor ex = new android.media.MediaExtractor();
                ex.setDataSource(r.mrFile);
                int tr = -1;
                for (int i = 0; i < ex.getTrackCount(); i++) { String m = ex.getTrackFormat(i).getString(android.media.MediaFormat.KEY_MIME); if (m != null && m.startsWith("video/")) tr = i; }
                List<Long> tl = new ArrayList<Long>();
                if (tr >= 0) { ex.selectTrack(tr); while (ex.getSampleTime() >= 0) { tl.add(ex.getSampleTime() * 1000); ex.advance(); } }
                ex.release();
                long[] e = new long[tl.size()];
                for (int i = 0; i < e.length; i++) e[i] = tl.get(i);
                Arrays.sort(e);
                double[] q = rate(e);
                best = Math.max(best, (int) Math.round(q[0]));
                msg += rateLine("soubor z MediaRecorderu", e.length, q) + String.format(Locale.US, "  soubor %.1f MB%n", new java.io.File(r.mrFile).length() / 1048576.0);
                if (e.length >= 20) {
                    long d0 = SystemClock.elapsedRealtime();
                    LineGl g = StripMaker.make(r.mrFile, o.size.getWidth(), o.size.getHeight(), new float[]{0.5f, 0.02f, 0.5f, 0.98f}, Math.min(720, o.size.getHeight()), e.length,
                            new float[]{1, 0, 0, 0, 0, -1, 0, 0, 0, 0, 1, 0, 0, 1, 0, 1}, null);
                    msg += String.format(Locale.US, "  pás ze souboru: %d snímků za %.1f s%n", g.times().length, (SystemClock.elapsedRealtime() - d0) / 1000.0);
                    bm = g.bitmap(); what = "MediaRecorder";
                    g.release();
                }
            } catch (Throwable ex2) { msg += "  ✗ soubor z MediaRecorderu: " + ex2 + "\n"; }
        }
        if (bm == null && r.dir != null && r.dir.frames >= 20) { bm = r.dir.bitmap(); what = "přímé čtení"; }
        if (bm == null && r.units.size() > 20) {
            r.stage = "dekóduji video";
            long d0 = SystemClock.elapsedRealtime();
            String de = decode(o, r);
            double sec = (SystemClock.elapsedRealtime() - d0) / 1000.0;
            if (r.dec != null) {
                long[] g = r.dec.times(); double[] q = rate(g);
                best = Math.max(best, (int) Math.round(q[0]));
                msg += rateLine("po dekódování v telefonu", g.length, q)
                        + String.format(Locale.US, "  dekódování a čtení čáry: %.1f s (%.0f snímků/s, %.1f× pomaleji než skutečnost)%n", sec, g.length / Math.max(0.01, sec), sec / 4.5);
                if (de != null) msg += "  ⚠ dekodér: " + de + "\n";
                if (r.dec.frames >= 20) { bm = r.dec.bitmap(); what = "dekódované video"; }
            } else msg += "  ✗ dekódování: " + de + "\n";
        }
        if (bm == null && r.gl != null && r.gl.frames >= 20) { bm = r.gl.bitmap(); what = "náhled"; }
        measuredFps = Math.max(measuredFps, best);
        if ((r.mc != null || r.mr != null) && best > 0) prefs.edit().putInt("ff_meas_" + o.label, best).apply();   // 0.13: pro úvodní obrazovku foto finiše
        final Bitmap fbm = bm;
        final String fw = what;
        ui.post(new Runnable() {
            public void run() {
                if (fbm == null) return;
                stripV.setImageBitmap(fbm); stripV.setVisibility(View.VISIBLE);
                stripT.setText("Pás foto finiše ze středové čáry obrazu (" + fw + "): " + fbm.getWidth() + " snímků (" + Math.round(fbm.getWidth() / 4.5)
                        + " za s). Zleva doprava čas; telefon na šířku = svislá čára, na výšku = vodorovná.");
                stripT.setVisibility(View.VISIBLE);
            }
        });
        end(o, r, msg);
    }

    /** Dekódování zakódovaného videa po jednom snímku do GlStrip (čeká na zpracování každého snímku). Vrací chybu nebo null. */
    String decode(Opt o, Run r) {
        MediaCodec dc = null;
        try {
            r.dec = new GlStrip(o.size.getWidth(), o.size.getHeight(), 5);
            Surface s = r.dec.start();
            MediaFormat f = r.outFmt;
            boolean cfgUnits = f == null;
            if (f == null) f = MediaFormat.createVideoFormat("video/avc", o.size.getWidth(), o.size.getHeight());
            dc = MediaCodec.createDecoderByType("video/avc");
            dc.configure(f, s, null, 0);
            dc.start();
            List<Object[]> u;
            synchronized (r.units) { u = new ArrayList<Object[]>(r.units); }
            MediaCodec.BufferInfo bi = new MediaCodec.BufferInfo();
            int in = 0;
            boolean inEos = false, outEos = false;
            long t0 = SystemClock.elapsedRealtime();
            while (!outEos && SystemClock.elapsedRealtime() - t0 < 100000) {
                if (!inEos) {
                    int ii = dc.dequeueInputBuffer(2000);
                    if (ii >= 0) {
                        while (in < u.size() && !cfgUnits && (((Integer) u.get(in)[2]) & MediaCodec.BUFFER_FLAG_CODEC_CONFIG) != 0) in++;
                        if (in < u.size()) {
                            Object[] x = u.get(in++);
                            byte[] d = (byte[]) x[0];
                            java.nio.ByteBuffer b = dc.getInputBuffer(ii);
                            b.clear(); b.put(d);
                            int fl = ((Integer) x[2]) & (MediaCodec.BUFFER_FLAG_CODEC_CONFIG | MediaCodec.BUFFER_FLAG_KEY_FRAME);
                            dc.queueInputBuffer(ii, 0, d.length, (Long) x[1], fl);
                        } else { dc.queueInputBuffer(ii, 0, 0, 0, MediaCodec.BUFFER_FLAG_END_OF_STREAM); inEos = true; }
                    }
                }
                int oi = dc.dequeueOutputBuffer(bi, 2000);
                if (oi >= 0) {
                    boolean eos = (bi.flags & MediaCodec.BUFFER_FLAG_END_OF_STREAM) != 0, show = bi.size > 0;
                    dc.releaseOutputBuffer(oi, show);
                    if (show) r.dec.avail.tryAcquire(500, java.util.concurrent.TimeUnit.MILLISECONDS);
                    if (eos) outEos = true;
                }
            }
            return outEos ? null : "nedokončeno (" + r.dec.frames + " z " + u.size() + ")";
        } catch (Throwable e) {
            return e.toString();
        } finally {
            if (dc != null) { try { dc.stop(); } catch (Throwable ignored) { } try { dc.release(); } catch (Throwable ignored) { } }
        }
    }

    /**
     * 0.5 pokus: ImageReader YUV s příznakem použití „kodér videa“ – telefon ho bere jako záznamový výstup (plná rychlost) a snímky jdou přímo
     * do aplikace bez kódování. ImageReader.newInstance s usage je až v Androidu 10 (API 29) → reflexí.
     */
    static class DirectStrip {
        final int w, h, n, max;
        HandlerThread th;
        android.media.ImageReader ir;
        final List<byte[]> cols = new ArrayList<byte[]>();
        final List<Long> ts = new ArrayList<Long>();
        volatile int frames;
        volatile boolean stop;
        String err;

        DirectStrip(int w, int h, int seconds) { this.w = w; this.h = h; n = Math.min(h, 1080); max = 480 * seconds; }

        Surface start() throws Exception {
            if (Build.VERSION.SDK_INT < 29) throw new Exception("potřebuje Android 10");
            Method m = android.media.ImageReader.class.getMethod("newInstance", int.class, int.class, int.class, int.class, long.class);
            ir = (android.media.ImageReader) m.invoke(null, w, h, android.graphics.ImageFormat.YUV_420_888, 12, 0x10000L | 0x3L);   // VIDEO_ENCODE | CPU_READ_OFTEN
            th = new HandlerThread("primo");
            th.start();
            ir.setOnImageAvailableListener(new android.media.ImageReader.OnImageAvailableListener() {
                public void onImageAvailable(android.media.ImageReader rd) {
                    android.media.Image im = null;
                    try {
                        im = rd.acquireNextImage();
                        if (im == null || stop) return;
                        frames++;
                        long t = im.getTimestamp();
                        byte[] c = null;
                        if (cols.size() < max) c = column(im);
                        synchronized (DirectStrip.this) { ts.add(t); if (c != null) cols.add(c); }
                    } catch (Throwable e) {
                        if (err == null) err = e.toString();
                    } finally {
                        if (im != null) im.close();
                    }
                }
            }, new Handler(th.getLooper()));
            return ir.getSurface();
        }

        /** Středový sloupec (x = w / 2) jako RGBA, index 0 = dole (stejně jako GlStrip). */
        byte[] column(android.media.Image im) {
            android.media.Image.Plane[] p = im.getPlanes();
            java.nio.ByteBuffer yb = p[0].getBuffer(), ub = p[1].getBuffer(), vb = p[2].getBuffer();
            int yr = p[0].getRowStride(), yp = p[0].getPixelStride(), ur = p[1].getRowStride(), up = p[1].getPixelStride(), vr = p[2].getRowStride(), vp = p[2].getPixelStride();
            int x = w / 2;
            byte[] c = new byte[n * 4];
            for (int i = 0; i < n; i++) {
                int y = (int) ((long) i * h / n);
                int Y = yb.get(y * yr + x * yp) & 0xff, U = (ub.get((y / 2) * ur + (x / 2) * up) & 0xff) - 128, V = (vb.get((y / 2) * vr + (x / 2) * vp) & 0xff) - 128;
                int R = clamp(Y + (int) (1.402f * V)), G = clamp(Y - (int) (0.344f * U + 0.714f * V)), B = clamp(Y + (int) (1.772f * U));
                int o = (n - 1 - i) * 4;
                c[o] = (byte) R; c[o + 1] = (byte) G; c[o + 2] = (byte) B; c[o + 3] = (byte) 255;
            }
            return c;
        }

        static int clamp(int v) { return v < 0 ? 0 : v > 255 ? 255 : v; }

        synchronized long[] times() {
            long[] a = new long[ts.size()];
            for (int i = 0; i < a.length; i++) a[i] = ts.get(i);
            return a;
        }

        synchronized Bitmap bitmap() { return GlStrip.toBitmap(cols, n); }

        void release() {
            stop = true;
            try { if (ir != null) ir.close(); } catch (Throwable ignored) { }
            if (th != null) th.quitSafely();
        }
    }

    /** {snímky/s bez první půlsekundy, medián intervalu ms, nejdelší mezera ms, vynechané} */
    static double[] rate(long[] t) {
        if (t.length < 20) return new double[]{0, 0, 0, 0};
        int a = 0;
        while (a < t.length - 20 && t[a] < t[0] + 500_000_000L) a++;
        int m = t.length - a;
        double span = (t[t.length - 1] - t[a]) / 1e9;
        double[] g = new double[m - 1];
        for (int i = a + 1; i < t.length; i++) g[i - a - 1] = (t[i] - t[i - 1]) / 1e6;
        double[] sg = g.clone();
        Arrays.sort(sg);
        double med = sg[sg.length / 2];
        int drop = 0;
        for (double x : g) if (med > 0 && x > med * 1.5) drop += (int) Math.round(x / med) - 1;
        return new double[]{span > 0 ? (m - 1) / span : 0, med, sg[sg.length - 1], drop};
    }

    static String rateLine(String what, int n, double[] q) {
        if (n < 20) return "  " + what + ": jen " + n + " snímků\n";
        return String.format(Locale.US, "  %s: %.1f snímků/s (po %.2f ms, nejdelší mezera %.1f ms, vynecháno %.0f; celkem %d)%n", what, q[0], q[1], q[2], q[3], n);
    }

    /** Skutečné snímky/s (bez první půlsekundy – náběh expozice), vynechané snímky, expozice, převod času snímku. */
    String evaluate(Opt o, List<long[]> all, boolean realtime) {
        List<long[]> fr;
        synchronized (all) { fr = new ArrayList<long[]>(all); }
        StringBuilder sb = new StringBuilder("Zkouška: " + o.label + "\n");
        if (fr.size() < 20) { sb.append("  ✗ snímky nepřišly (").append(fr.size()).append(")\n"); measuredFps = 0; return sb.toString(); }
        Collections.sort(fr, new Comparator<long[]>() {
            public int compare(long[] a, long[] b) { return Long.compare(a[0], b[0]); }
        });
        long t0 = fr.get(0)[0] + 500_000_000L;
        List<long[]> u = new ArrayList<long[]>();
        for (long[] f : fr) if (f[0] >= t0) u.add(f);
        if (u.size() < 20) u = fr;
        double span = (u.get(u.size() - 1)[0] - u.get(0)[0]) / 1e9;
        double fps = (u.size() - 1) / span;
        double[] gaps = new double[u.size() - 1];
        for (int i = 1; i < u.size(); i++) gaps[i - 1] = (u.get(i)[0] - u.get(i - 1)[0]) / 1e6;
        double[] sg = gaps.clone(); Arrays.sort(sg);
        double med = sg[sg.length / 2], mx = sg[sg.length - 1];
        int drop = 0;
        for (double g : gaps) if (g > med * 1.5) drop += (int) Math.round(g / med) - 1;
        measuredFps = (int) Math.round(fps);
        sb.append(String.format(Locale.US, "  výsledky snímání hlásí %.1f snímků/s (snímek po %.2f ms, nejdelší mezera %.1f ms, vynecháno %d z %d)%n",
                fps, med, mx, drop, u.size() + drop));
        List<Long> ex = new ArrayList<Long>();
        for (long[] f : u) if (f[1] > 0) ex.add(f[1]);
        if (!ex.isEmpty()) {
            Collections.sort(ex);
            long e = ex.get(ex.size() / 2);
            sb.append(String.format(Locale.US, "  expozice 1/%.0f s", 1e9 / e));
            double blurMs = e / 1e6;
            sb.append(blurMs > 2 ? " – ⚠ při 5 m/s rozmaz " + Math.round(blurMs * 5) + " mm, chce to víc světla\n" : " ✓\n");
        } else sb.append("  expozici telefon nehlásí\n");
        long[] last = u.get(u.size() - 1);
        double dRt = (last[2] - last[0]) / 1e6, dMono = (last[3] - last[0]) / 1e6;
        if (realtime || (dRt >= 0 && dRt < 500)) sb.append(String.format(Locale.US, "  čas snímku jde převést na čas serveru ✓ (snímek dorazí za %.0f ms)%n", dRt));
        else if (dMono >= 0 && dMono < 500) sb.append(String.format(Locale.US, "  čas snímku jde převést přes monotónní hodiny ✓ (snímek dorazí za %.0f ms)%n", dMono));
        else sb.append(String.format(Locale.US, "  ⚠ čas snímku má neznámý základ (rozdíl %.0f / %.0f ms) – čas by se musel srovnat podle průjezdu%n", dRt, dMono));
        return sb.toString();
    }

    // ---------- výsledek ----------

    void computeVerdict() {
        int f = measuredFps > 0 ? measuredFps : bestFps;
        if (measuredFps > 0 && measuredFps < 110) verdict = "⚠ Při zkoušce jen " + measuredFps + " snímků/s – zkuste jinou volbu";
        else if (f >= 200) verdict = "✅ Telefon umí 240 snímků/s – vhodný pro foto finiš v aplikaci";
        else if (f >= 110) verdict = "✅ Telefon umí 120 snímků/s – vhodný pro foto finiš v aplikaci";
        else if (opts.isEmpty()) verdict = "❌ Zpomalené snímání aplikacím nenabízí – zůstává zpomalené video z Fotoaparátu (nahrát v administraci)";
        else if (measuredFps == 0) verdict = "⚠ Zpomalené snímání se nepodařilo ověřit – zkuste zkoušku";
        if (measuredFps == 0 && bestFps > 0) verdict += " (podle údajů telefonu, zkouška zatím neproběhla)";
    }

    String report() {
        computeVerdict();
        return "SUP Fotofiniš " + VER + " – test telefonu\n"
                + Build.MANUFACTURER + " " + Build.MODEL + ", Android " + Build.VERSION.RELEASE + " (API " + Build.VERSION.SDK_INT + ")\n"
                + verdict + "\n\n" + testInfo + (testInfo.isEmpty() ? "" : "\n") + clockInfo + (clockInfo.isEmpty() ? "" : "\n") + camInfo;
    }

    void render() {
        computeVerdict();
        verdictV.setText(verdict);
        out.setText(report());
    }
}
