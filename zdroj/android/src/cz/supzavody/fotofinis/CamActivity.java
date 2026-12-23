package cz.supzavody.fotofinis;

import android.app.Activity;
import android.content.Context;
import android.content.SharedPreferences;
import android.graphics.Bitmap;
import android.graphics.Color;
import android.graphics.Matrix;
import android.graphics.SurfaceTexture;
import android.view.TextureView;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.hardware.display.DisplayManager;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.SystemClock;
import android.util.Base64;
import android.util.Size;
import android.util.TypedValue;
import android.view.Gravity;
import android.view.Surface;
import android.view.View;
import android.view.ViewGroup;
import android.view.WindowManager;
import android.widget.ArrayAdapter;
import android.widget.Button;
import android.widget.FrameLayout;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.SeekBar;
import android.widget.Spinner;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.File;
import java.security.SecureRandom;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.Comparator;
import java.util.List;
import java.util.Locale;

/**
 * 0.7: kamera pro foto finiš přes celou obrazovku. Obraz se otáčí s telefonem (aktivita sleduje snímač polohy, náhled se natočí podle
 * otočení displeje; ↻ přidá ruční pootočení, kdyby telefon obraz otočil jinak). Nahoře rozjížďka a hodiny, dole čára (│ ─ ↻) a ⏺ / ⏹,
 * nad tím stav a hotový pás. Po ⏹ telefon složí pás z každého snímku a pošle ho k rozjížďce (camAppStrip). Video zůstává v telefonu.
 */
public class CamActivity extends Activity {
    static final long MAX_JPG = 1900 * 1024;

    SharedPreferences prefs;
    Api api;
    Handler ui;
    MainActivity.Opt o;
    LineView view;
    Spinner heatS;
    TextView statusV, clockV, infoV;
    Button recBtn, retryBtn, vidBtn;
    String vidUid;   // 0.14: záznam, jehož video jde nahrát
    ImageView stripV;
    LinearLayout stripBox;
    final List<String[]> heats = new ArrayList<String[]>();
    LiveCam cam;
    boolean recording, busy;
    long recT0;
    String curUid;
    int recRot;   // 0.15: otočení náhledu při ⏺ (video se pak přehrává ve stejné poloze)
    DisplayManager.DisplayListener dl;
    /** 0.8: náhled přes TextureView (ff_tv) – když se náhled přes OpenGL zasekne, aplikace jednou sama přepne. */
    TextureView tv;
    // 0.9: zoom a automatické natáčení podle startu rozjížďky
    TextView zoomV, autoV;
    long rev = -1, autoEnd = 0, lastPoll = 0;
    boolean polling;
    final java.util.Set<String> recorded = new java.util.HashSet<String>();

    int maxSec() { return Math.max(5, Math.min(60, 19000 / Math.max(30, o.fps))); }
    /** 0 vypnuto, 1 podle startu (X s po startu), 2 podle dojezdů (0.19: Y s před prvním klepnutým dojezdem). */
    int amode() { return prefs.getInt("ff_amode", prefs.getBoolean("ff_auto", false) ? 1 : 0); }
    boolean auto() { return amode() > 0; }
    int pre() { return Math.max(1, Math.min(10, prefs.getInt("ff_pre", 5))); }
    int fmax() { return Math.max(3, Math.min(maxSec() - pre(), prefs.getInt("ff_fmax", 25))); }
    int tail() { return Math.max(0, Math.min(15, prefs.getInt("ff_tail", 3))); }
    int delay() { return prefs.getInt("ff_delay", 40); }
    int dur() { return Math.min(maxSec(), prefs.getInt("ff_dur", 25)); }
    long nowS() { return System.currentTimeMillis() + Math.round(api.err >= 0 ? api.off : 0); }
    boolean tvMode, waitTv;
    int switched;

    int dp(float v) { return (int) TypedValue.applyDimension(TypedValue.COMPLEX_UNIT_DIP, v, getResources().getDisplayMetrics()); }

    @Override
    protected void onCreate(Bundle b) {
        super.onCreate(b);
        prefs = getSharedPreferences("supff", MODE_PRIVATE);
        api = Finish.Store.api(prefs);
        ui = new Handler(getMainLooper());
        Bundle x = getIntent().getExtras();
        o = new MainActivity.Opt();
        o.id = x.getString("id"); o.size = new Size(x.getInt("w"), x.getInt("h")); o.fps = x.getInt("fps"); o.lo = x.getInt("lo"); o.label = x.getString("label");
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON | WindowManager.LayoutParams.FLAG_FULLSCREEN);
        build();
        String ln = prefs.getString("ff_line", "");
        if (!ln.isEmpty()) {
            String[] p = ln.split(",");
            if (p.length == 4) for (int i = 0; i < 4; i++) try { view.line[i] = Float.parseFloat(p[i]); } catch (Exception ignored) { }
        }
        rotate();
        dl = new DisplayManager.DisplayListener() {
            public void onDisplayAdded(int id) { }
            public void onDisplayRemoved(int id) { }
            public void onDisplayChanged(int id) { rotate(); }
        };
        ((DisplayManager) getSystemService(Context.DISPLAY_SERVICE)).registerDisplayListener(dl, ui);
        int probe = prefs.getInt("ff_probe", -1);
        if (probe >= 0) {   // minule se kamera s tímto náhledem nerozběhla (zaseknutí) → další způsob
            prefs.edit().putInt("ff_mode", (probe + 1) % LiveCam.MODES.length).remove("ff_probe").commit();
            statusV.setText("Minule se náhled zasekl – zkouším: " + LiveCam.MODES[mode()] + ".");
        }
        loadHeats();
        if (api.loggedIn() && (api.err < 0 || SystemClock.elapsedRealtime() - api.syncedAt > 300000)) clock(); else showClock();
        if (Finish.Store.pending != null) { statusV.setText("⚠ Neodeslaný pás " + Finish.Store.pendingInfo); retryBtn.setVisibility(View.VISIBLE); }
    }

    /** Obraz náhledu je natočený pro přirozenou polohu telefonu – při otočení displeje se otočí opačně; k tomu ruční pootočení. */
    void rotate() {
        int r = getWindowManager().getDefaultDisplay().getRotation();
        int deg = r == Surface.ROTATION_90 ? 90 : r == Surface.ROTATION_180 ? 180 : r == Surface.ROTATION_270 ? 270 : 0;
        int nr = (360 - deg + prefs.getInt("ff_rot", 0)) % 360;
        if (nr != view.rot) { view.rot = nr; view.invalidate(); }
        tvTransform();
    }

    /** Obraz v TextureView: poměr stran obrazu, otočení jako čára, vycentrovat. */
    void tvTransform() {
        if (!tvMode || tv == null || cam == null || !cam.hasLive() || tv.getWidth() == 0) return;
        float W = tv.getWidth(), H = tv.getHeight();
        int rw = cam.imgW(), rh = cam.imgH();
        float iwr = view.rot % 180 == 0 ? rw : rh, ihr = view.rot % 180 == 0 ? rh : rw, k = Math.min(W / iwr, H / ihr);
        Matrix m = new Matrix();
        m.setScale(rw * k / W, rh * k / H);
        m.postTranslate(-rw * k / 2, -rh * k / 2);
        m.postRotate(view.rot);
        m.postTranslate(W / 2, H / 2);
        tv.setTransform(m);
        if (view.ow != rw || view.oh != rh) { view.ow = rw; view.oh = rh; }
        view.invalidate();
    }

    void immersive() {
        getWindow().getDecorView().setSystemUiVisibility(View.SYSTEM_UI_FLAG_IMMERSIVE_STICKY | View.SYSTEM_UI_FLAG_FULLSCREEN | View.SYSTEM_UI_FLAG_HIDE_NAVIGATION
                | View.SYSTEM_UI_FLAG_LAYOUT_FULLSCREEN | View.SYSTEM_UI_FLAG_LAYOUT_HIDE_NAVIGATION | View.SYSTEM_UI_FLAG_LAYOUT_STABLE);
    }

    /** 0.18: tlačítko nad obrazem – ostré hrany, poloprůhledné černé, písmo Barlow. */
    Button small(LinearLayout p, String s, View.OnClickListener l) {
        Button b = new Button(this);
        b.setText(s); b.setAllCaps(false); b.setTextColor(Color.WHITE); b.setTextSize(17); b.setTypeface(Ui.display(this));
        b.setPadding(0, 0, 0, 0); b.setStateListAnimator(null);
        b.setBackground(Ui.press(Color.argb(150, 0, 0, 0), Color.argb(220, 40, 60, 70), Color.argb(130, 255, 255, 255), dp(1)));
        b.setOnClickListener(l);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(dp(44), dp(44));
        lp.setMargins(dp(3), dp(3), dp(3), dp(3));
        p.addView(b, lp);
        return b;
    }

    TextView label(float sp, boolean bold) {
        TextView t = new TextView(this);
        t.setTextColor(Color.WHITE); t.setTextSize(sp);
        if (bold) t.setTypeface(Ui.display(this));
        t.setShadowLayer(4, 0, 1, Color.BLACK);
        return t;
    }

    LinearLayout ctl, lineBox, zoomPanel, info;
    LinearLayout.LayoutParams recLp;
    Button zoomBtn;
    SeekBar zoomBar;
    TextView zoomMax;
    long zoomTap;
    static final int BAR = 0xb4000000;

    void build() {
        FrameLayout fr = new FrameLayout(this);
        fr.setBackgroundColor(Color.BLACK);
        tv = new TextureView(this);
        tv.setSurfaceTextureListener(new TextureView.SurfaceTextureListener() {
            public void onSurfaceTextureAvailable(SurfaceTexture st, int w, int h) { if (waitTv) { waitTv = false; openCam(); } }
            public void onSurfaceTextureSizeChanged(SurfaceTexture st, int w, int h) { tvTransform(); }
            public boolean onSurfaceTextureDestroyed(SurfaceTexture st) { return true; }
            public void onSurfaceTextureUpdated(SurfaceTexture st) {
                if (cam == null || cam.tvTex != st) return;
                boolean first = !cam.hasLive();
                cam.tvUpdated();
                if (first) tvTransform();
                if (cam.tvFrames == 5) previewOk(cam);
            }
        });
        tv.setVisibility(View.GONE);
        fr.addView(tv, new FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
        view = new LineView(this);
        view.fill = true;
        view.msg = "Spouštím kameru…";
        view.onChange = new Runnable() { public void run() {
            float[] l = view.line;
            prefs.edit().putString("ff_line", l[0] + "," + l[1] + "," + l[2] + "," + l[3]).apply();
        } };
        fr.addView(view, new FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));

        // horní lišta (0.18): ✕, rozjížďka přes celou šířku, ⏱ automatika, ⋮ další volby; pod tím hodiny a automatika
        top = new LinearLayout(this);
        top.setOrientation(LinearLayout.VERTICAL);
        top.setBackgroundColor(BAR);
        top.setPadding(dp(4), dp(2), dp(4), dp(4));
        LinearLayout r1 = new LinearLayout(this);
        r1.setOrientation(LinearLayout.HORIZONTAL);
        r1.setGravity(Gravity.CENTER_VERTICAL);
        small(r1, "✕", new View.OnClickListener() { public void onClick(View v) { if (!recording && !busy) finish(); } });
        heatS = new Spinner(this);
        r1.addView(heatS, new LinearLayout.LayoutParams(0, dp(48), 1));
        small(r1, "⏱", new View.OnClickListener() { public void onClick(View v) { autoDialog(); } });
        small(r1, "⋮", new View.OnClickListener() { public void onClick(View v) { menu(v); } });
        top.addView(r1);
        LinearLayout r2 = new LinearLayout(this);
        r2.setOrientation(LinearLayout.HORIZONTAL);
        r2.setPadding(dp(8), 0, dp(8), 0);
        clockV = label(11, false); clockV.setTypeface(Ui.mono(this)); clockV.setTextColor(0xffcfd8dc);
        r2.addView(clockV);
        autoV = label(11, false); autoV.setTypeface(Ui.mono(this)); autoV.setTextColor(Ui.HL);
        autoV.setPadding(dp(10), 0, 0, 0);
        r2.addView(autoV);
        top.addView(r2);
        fr.addView(top, new FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT, Gravity.TOP));

        // nad ovládáním: stav, tlačítka po záznamu, hotový pás, posuvník zoomu
        info = new LinearLayout(this);
        info.setOrientation(LinearLayout.VERTICAL);
        info.setPadding(dp(8), 0, dp(8), dp(6));
        statusV = label(14, true);
        statusV.setBackgroundColor(BAR);
        statusV.setPadding(dp(10), dp(6), dp(10), dp(6));
        statusV.setShadowLayer(0, 0, 0, 0);
        statusV.setVisibility(View.GONE);
        statusV.addTextChangedListener(new android.text.TextWatcher() {   // prázdný stav = bez pruhu
            public void beforeTextChanged(CharSequence c, int a, int b, int d) { }
            public void onTextChanged(CharSequence c, int a, int b, int d) { }
            public void afterTextChanged(android.text.Editable e) { statusV.setVisibility(e.length() == 0 ? View.GONE : View.VISIBLE); }
        });
        info.addView(statusV, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT));
        LinearLayout acts = new LinearLayout(this);
        acts.setOrientation(LinearLayout.HORIZONTAL);
        retryBtn = barBtn(acts, "ODESLAT ZNOVU", new View.OnClickListener() { public void onClick(View v) { sendPending(api, CamActivity.this); } });
        vidBtn = barBtn(acts, "⬆ NAHRÁT VIDEO", new View.OnClickListener() { public void onClick(View v) { if (vidUid != null) askVideo(vidUid); } });
        info.addView(acts);
        stripBox = new LinearLayout(this);
        stripBox.setOrientation(LinearLayout.VERTICAL);
        stripBox.setBackgroundColor(BAR);
        stripBox.setPadding(dp(6), dp(6), dp(6), dp(6));
        stripBox.setVisibility(View.GONE);
        stripV = new ImageView(this);
        stripV.setScaleType(ImageView.ScaleType.FIT_XY);
        stripBox.addView(stripV, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(100)));
        infoV = label(12, false);
        stripBox.addView(infoV);
        stripBox.setOnClickListener(new View.OnClickListener() { public void onClick(View v) { stripBox.setVisibility(View.GONE); } });
        LinearLayout.LayoutParams sl = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        sl.topMargin = dp(4);
        info.addView(stripBox, sl);
        buildZoomPanel();
        LinearLayout.LayoutParams zl = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        zl.topMargin = dp(4);
        info.addView(zoomPanel, zl);
        fr.addView(info, new FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT, Gravity.BOTTOM));

        // ovládání: čára (│ ─ ↻), ⏺, zoom – nastojato dole, naležato ve sloupci vpravo
        ctl = new LinearLayout(this);
        ctl.setBackgroundColor(BAR);
        ctl.setGravity(Gravity.CENTER);
        lineBox = new LinearLayout(this);
        lineBox.setGravity(Gravity.CENTER);
        small(lineBox, "│", new View.OnClickListener() { public void onClick(View v) { if (!recording && !busy) view.preset(true); } });
        small(lineBox, "─", new View.OnClickListener() { public void onClick(View v) { if (!recording && !busy) view.preset(false); } });
        small(lineBox, "↻", new View.OnClickListener() { public void onClick(View v) { prefs.edit().putInt("ff_rot", (prefs.getInt("ff_rot", 0) + 90) % 360).apply(); rotate(); } });
        recBtn = new Button(this);
        recBtn.setTextColor(Color.WHITE); recBtn.setTextSize(15); recBtn.setTypeface(Ui.display(this)); recBtn.setAllCaps(false);
        recBtn.setStateListAnimator(null); recBtn.setPadding(0, 0, 0, 0);
        recBtn.setOnClickListener(new View.OnClickListener() { public void onClick(View v) { if (recording) stopRec(); else startRec(); } });
        recLp = new LinearLayout.LayoutParams(dp(76), dp(76));
        zoomBtn = new Button(this);
        zoomBtn.setAllCaps(false); zoomBtn.setTextSize(16); zoomBtn.setTypeface(Ui.display(this)); zoomBtn.setStateListAnimator(null); zoomBtn.setPadding(0, 0, 0, 0);
        zoomBtn.setOnClickListener(new View.OnClickListener() { public void onClick(View v) { zoomClick(); } });
        fr.addView(ctl);
        setContentView(fr);
        layoutCtl();
        view.pinch = new LineView.Pinch() { public void by(float f) { if (cam != null) setZoom(cam.zoom * f); } };
        recUi();
        showAuto();
        zoomUi();
        ui.post(autoTick);
    }

    LinearLayout top;

    Button barBtn(LinearLayout p, String s, View.OnClickListener l) {
        Button b = new Button(this);
        b.setText(s); b.setAllCaps(false); b.setTypeface(Ui.display(this)); b.setTextSize(15); b.setTextColor(Color.BLACK); b.setStateListAnimator(null);
        b.setBackground(Ui.press(Ui.HL, 0xff5cc4f2, 0, 0));
        b.setPadding(dp(14), 0, dp(14), 0);
        b.setVisibility(View.GONE);
        b.setOnClickListener(l);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, dp(42));
        lp.setMargins(0, dp(4), dp(6), 0);
        p.addView(b, lp);
        return b;
    }

    /** Rozvržení ovládání podle polohy telefonu: nastojato pruh dole, naležato sloupec vpravo. */
    void layoutCtl() {
        boolean land = getResources().getConfiguration().orientation == android.content.res.Configuration.ORIENTATION_LANDSCAPE;
        int col = dp(84);
        ctl.removeAllViews();
        ctl.setOrientation(land ? LinearLayout.VERTICAL : LinearLayout.HORIZONTAL);
        lineBox.setOrientation(land ? LinearLayout.VERTICAL : LinearLayout.HORIZONTAL);
        LinearLayout.LayoutParams zb = new LinearLayout.LayoutParams(dp(56), dp(44));
        if (land) {
            ctl.setPadding(0, dp(8), 0, dp(8));
            ctl.addView(zoomBtn, zb);
            ctl.addView(gap(), new LinearLayout.LayoutParams(1, 0, 1));
            ctl.addView(recBtn, recLp);
            ctl.addView(gap(), new LinearLayout.LayoutParams(1, 0, 1));
            ctl.addView(lineBox);
            ctl.setLayoutParams(new FrameLayout.LayoutParams(col, ViewGroup.LayoutParams.MATCH_PARENT, Gravity.END));
        } else {
            ctl.setPadding(dp(8), dp(8), dp(12), dp(10));
            ctl.addView(lineBox);
            ctl.addView(gap(), new LinearLayout.LayoutParams(0, 1, 1));
            ctl.addView(recBtn, recLp);
            ctl.addView(gap(), new LinearLayout.LayoutParams(0, 1, 1));
            ctl.addView(zoomBtn, zb);
            ctl.setLayoutParams(new FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT, Gravity.BOTTOM));
        }
        FrameLayout.LayoutParams tp = (FrameLayout.LayoutParams) top.getLayoutParams();
        tp.rightMargin = land ? col : 0;
        top.setLayoutParams(tp);
        FrameLayout.LayoutParams ip = (FrameLayout.LayoutParams) info.getLayoutParams();
        ip.rightMargin = land ? col : 0;
        ip.bottomMargin = land ? 0 : dp(96);
        info.setLayoutParams(ip);
    }

    View gap() { return new View(this); }

    @Override
    public void onConfigurationChanged(android.content.res.Configuration c) {
        super.onConfigurationChanged(c);
        if (ctl != null) layoutCtl();
    }

    /** ⋮ – volby, které se používají málokdy. */
    void menu(View anchor) {
        String[] it = {"⟳ Obnovit rozjížďky", "👁 Jiný způsob náhledu (teď " + LiveCam.MODES[mode()] + ")", "🗂 Záznamy"};
        android.app.AlertDialog d = new android.app.AlertDialog.Builder(this).setItems(it, new android.content.DialogInterface.OnClickListener() {
            public void onClick(android.content.DialogInterface dd, int w) {
                if (w == 0) loadHeats();
                else if (w == 1) { if (!recording && !busy) nextMode("Jiný způsob náhledu…"); }
                else if (!recording && !busy) startActivity(new android.content.Intent(CamActivity.this, RecordsActivity.class));
            }
        }).create();
        d.setOnDismissListener(new android.content.DialogInterface.OnDismissListener() { public void onDismiss(android.content.DialogInterface dd) { immersive(); } });
        d.show();
    }

    // ---------- zoom (0.18: jedno tlačítko „2,4×“, klepnutí = posuvník, dvojklik = 1×) ----------

    void buildZoomPanel() {
        zoomPanel = new LinearLayout(this);
        zoomPanel.setOrientation(LinearLayout.VERTICAL);
        zoomPanel.setBackgroundColor(BAR);
        zoomPanel.setPadding(dp(12), dp(6), dp(12), dp(6));
        zoomPanel.setVisibility(View.GONE);
        LinearLayout r = new LinearLayout(this);
        r.setOrientation(LinearLayout.HORIZONTAL);
        r.setGravity(Gravity.CENTER_VERTICAL);
        TextView mn = label(13, true); mn.setText("1×");
        mn.setOnClickListener(new View.OnClickListener() { public void onClick(View v) { setZoom(1); } });
        r.addView(mn);
        zoomV = label(18, true); zoomV.setTextColor(Ui.HL); zoomV.setGravity(Gravity.CENTER);
        r.addView(zoomV, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
        zoomMax = label(13, true);
        zoomMax.setOnClickListener(new View.OnClickListener() { public void onClick(View v) { if (cam != null) setZoom(cam.maxZoom); } });
        r.addView(zoomMax);
        zoomPanel.addView(r);
        zoomBar = new SeekBar(this);
        zoomBar.setMax(1000);
        zoomBar.setOnSeekBarChangeListener(new SeekBar.OnSeekBarChangeListener() {
            public void onProgressChanged(SeekBar b, int p, boolean user) {
                if (!user || cam == null) return;
                setZoom((float) Math.exp(p / 1000.0 * Math.log(cam.maxZoom)));   // logaritmicky: 1× … max rovnoměrně
                zoomHide();
            }
            public void onStartTrackingTouch(SeekBar b) { ui.removeCallbacks(zoomOff); }
            public void onStopTrackingTouch(SeekBar b) { zoomHide(); }
        });
        zoomPanel.addView(zoomBar, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(36)));
    }

    final Runnable zoomOff = new Runnable() { public void run() { zoomPanel.setVisibility(View.GONE); zoomUi(); } };

    void zoomHide() { ui.removeCallbacks(zoomOff); ui.postDelayed(zoomOff, 4000); }

    void zoomClick() {
        if (cam == null || recording || busy) return;
        long now = SystemClock.uptimeMillis();
        if (now - zoomTap < 350) { zoomTap = 0; setZoom(1); zoomPanel.setVisibility(View.GONE); zoomUi(); return; }   // dvojklik = 1×
        zoomTap = now;
        zoomPanel.setVisibility(zoomPanel.getVisibility() == View.VISIBLE ? View.GONE : View.VISIBLE);
        if (zoomPanel.getVisibility() == View.VISIBLE) zoomHide();
        zoomUi();
    }

    /** Po otevření kamery: tlačítko zoomu jen u kamery, která zoom umí. */
    void zoomChips() { zoomUi(); }

    static String zf(float z) { return (Math.abs(z - Math.round(z)) < 0.05f ? String.valueOf(Math.round(z)) : String.format(Locale.US, "%.1f", z).replace('.', ',')) + "×"; }

    void zoomUi() {
        if (zoomBtn == null) return;
        boolean can = cam != null && cam.maxZoom > 1.01f;
        zoomBtn.setVisibility(can ? View.VISIBLE : View.INVISIBLE);
        if (!can) { zoomPanel.setVisibility(View.GONE); return; }
        boolean open = zoomPanel.getVisibility() == View.VISIBLE, on = cam.zoom > 1.01f;
        zoomBtn.setText(zf(cam.zoom));
        zoomBtn.setTextColor(open || on ? Color.BLACK : Color.WHITE);
        zoomBtn.setBackground(open || on ? Ui.rect(Ui.HL, 0, 0) : Ui.rect(Color.argb(150, 0, 0, 0), Color.argb(130, 255, 255, 255), dp(1)));
        zoomV.setText(zf(cam.zoom));
        zoomMax.setText(zf(cam.maxZoom));
        zoomBar.setProgress((int) Math.round(Math.log(Math.max(1, cam.zoom)) / Math.log(cam.maxZoom) * 1000));
    }

    void setZoom(float z) {
        if (cam == null || recording || busy) return;
        cam.setZoom(z);
        prefs.edit().putFloat("ff_zoom", cam.zoom).apply();
        zoomUi();
    }

    // ---------- automatické natáčení podle startu rozjížďky ----------

    void showAuto() {
        int m = amode();
        autoV.setText(m == 1 ? "auto: start +" + delay() + " s, " + dur() + " s" : m == 2 ? "auto: dojezdy −" + pre() + " s … +" + tail() + " s" : "");
    }

    void autoDialog() {
        if (recording || busy) return;
        LinearLayout p = new LinearLayout(this);
        p.setOrientation(LinearLayout.VERTICAL);
        p.setPadding(dp(20), dp(8), dp(20), 0);
        final android.widget.RadioGroup rg = new android.widget.RadioGroup(this);
        String[] ms = {"Vypnuto (jen ⏺ / ⏹)", "Podle startu rozjížďky", "Podle dojezdů z časomíry"};
        for (int i = 0; i < 3; i++) { android.widget.RadioButton rb = new android.widget.RadioButton(this); rb.setText(ms[i]); rb.setId(100 + i); rg.addView(rb); }
        rg.check(100 + amode());
        p.addView(rg);
        final LinearLayout bs = new LinearLayout(this), bf = new LinearLayout(this);
        bs.setOrientation(LinearLayout.VERTICAL); bf.setOrientation(LinearLayout.VERTICAL);
        final android.widget.EditText d1 = num(bs, "Začít … s po startu (dojezd prvních)", delay());
        final android.widget.EditText d2 = num(bs, "Natáčet … s (nejvýš " + maxSec() + " s)", dur());
        hint(bs, "Rozjížďku, která právě odstartovala v časomíře, aplikace vybere sama a natáčení spustí i zastaví podle času od startu.");
        final android.widget.EditText f1 = num(bf, "Předzáznam … s před prvním dojezdem (1–10)", pre());
        final android.widget.EditText f2 = num(bf, "Nejdéle … s od prvního dojezdu", fmax());
        final android.widget.EditText f3 = num(bf, "Konec … s po posledním dojezdu", tail());
        hint(bf, "Časoměřič klepe dojezdy v časomíře (pohled Rozjížďky) – u rozjížděk s měřením času i bez něj. Telefon drží posledních pár sekund v paměti a uloží video "
                + "od předzáznamu před prvním klepnutým dojezdem; skončí po posledním dojezdu (když dojedou všichni nebo se výsledek uloží), nejpozději po nastavené době."
                + (cam != null && !cam.canPre() ? " ⚠ Zvolený způsob náhledu předzáznam neumí – natáčení začne až s prvním dojezdem (👁 přepne způsob náhledu)." : ""));
        p.addView(bs); p.addView(bf);
        final Runnable vis = new Runnable() { public void run() { int c = rg.getCheckedRadioButtonId() - 100; bs.setVisibility(c == 1 ? View.VISIBLE : View.GONE); bf.setVisibility(c == 2 ? View.VISIBLE : View.GONE); } };
        rg.setOnCheckedChangeListener(new android.widget.RadioGroup.OnCheckedChangeListener() { public void onCheckedChanged(android.widget.RadioGroup g, int id) { vis.run(); } });
        vis.run();
        ScrollView sv = new ScrollView(this);
        sv.addView(p);
        new android.app.AlertDialog.Builder(this).setTitle("Automatické natáčení").setView(sv)
                .setPositiveButton("Uložit", new android.content.DialogInterface.OnClickListener() {
                    public void onClick(android.content.DialogInterface d, int w) {
                        android.content.SharedPreferences.Editor e = prefs.edit().putInt("ff_amode", Math.max(0, rg.getCheckedRadioButtonId() - 100)).remove("ff_auto")
                                .putInt("ff_delay", val(d1, 0, 3600, delay())).putInt("ff_dur", val(d2, 3, maxSec(), dur()));
                        int pr = val(f1, 1, 10, pre());
                        e.putInt("ff_pre", pr).putInt("ff_fmax", val(f2, 3, Math.max(3, maxSec() - pr), fmax())).putInt("ff_tail", val(f3, 0, 15, tail())).apply();
                        rev = -1;
                        armed = null; if (cam != null) cam.setPre(0);
                        showAuto();
                        immersive();
                    }
                })
                .setNegativeButton("Zrušit", null).show();
    }

    android.widget.EditText num(LinearLayout p, String label, int v) {
        TextView t = new TextView(this); t.setText(label); t.setPadding(0, dp(8), 0, 0); p.addView(t);
        android.widget.EditText e = new android.widget.EditText(this);
        e.setInputType(android.text.InputType.TYPE_CLASS_NUMBER); e.setText(String.valueOf(v)); p.addView(e);
        return e;
    }

    void hint(LinearLayout p, String s) { TextView t = new TextView(this); t.setText(s); t.setTextSize(12); t.setPadding(0, dp(6), 0, dp(4)); p.addView(t); }

    static int val(android.widget.EditText e, int min, int max, int def) {
        try { return Math.max(min, Math.min(max, Integer.parseInt(e.getText().toString().trim()))); } catch (Exception x) { return def; }
    }

    // 0.19: natáčení podle dojezdů – stav dojezdů rozjížďky (camPing)
    String armed, finSid;
    volatile boolean pinging;
    volatile long pNow, pFirst = -1, pLast = -1;
    volatile int pN, pOf;
    volatile String pSid;
    long lastPing;

    void pingHeat(final String sid) {
        if (pinging || SystemClock.elapsedRealtime() - lastPing < 900) return;
        pinging = true;
        lastPing = SystemClock.elapsedRealtime();
        new Thread(new Runnable() {
            public void run() {
                try {
                    org.json.JSONObject r = api.ping(sid);
                    pNow = r.getLong("now"); pFirst = r.isNull("first") ? -1 : r.getLong("first"); pLast = r.isNull("last") ? -1 : r.getLong("last");
                    pN = r.optInt("n"); pOf = r.optInt("of"); pSid = r.isNull("sid") ? null : r.getString("sid");
                }
                catch (Exception ignored) { }
                pinging = false;
            }
        }).start();
    }

    /** Při natáčení podle dojezdů: konec po posledním dojezdu (všichni dojeli / výsledek uložen) + konec, nejpozději první + nejdéle. */
    void finUpdate() {
        if (finSid == null) return;
        pingHeat(finSid);
        if (!finSid.equals(pSid)) return;
        if (pFirst < 0) { autoEnd = nowS(); return; }   // dojezdy vymazané
        long end = pFirst + fmax() * 1000L;
        boolean done = false;
        for (String[] h : heats) if (h[0].equals(finSid) && "1".equals(h[2])) done = true;
        if ((pOf > 0 && pN >= pOf) || done) end = Math.min(end, Math.max(pLast, 0) + tail() * 1000L);
        autoEnd = end;
    }

    /** Každou sekundu: při automatice hlídat start rozjížďky (timingPoll → camHeats), vybrat ji, spustit a zastavit natáčení. */
    final Runnable autoTick = new Runnable() {
        public void run() {
            if (isFinishing()) return;
            ui.postDelayed(this, 500);
            if (recording && finSid != null) finUpdate();
            if (recording && autoEnd > 0 && nowS() >= autoEnd) { stopRec(); return; }
            if (!auto() || !api.loggedIn()) return;
            if (!polling && SystemClock.elapsedRealtime() - lastPoll > 2000) {
                polling = true;
                lastPoll = SystemClock.elapsedRealtime();
                new Thread(new Runnable() {
                    public void run() {
                        try {
                            long[] p = api.poll(rev);
                            if (p[1] == 1 || rev < 0) {
                                final List<String[]> h = api.heats();
                                rev = p[0];
                                ui.post(new Runnable() { public void run() { heats.clear(); heats.addAll(h); fillHeats(); } });
                            }
                        } catch (Exception ignored) { }
                        polling = false;
                    }
                }).start();
            }
            decide();
        }
    };

    void decide() {
        if (recording || busy || cam == null) return;
        if (amode() == 2) { decideFin(); return; }
        long now = nowS();
        // nejnovější odstartovaná a nedokončená rozjížďka (posledních 15 min)
        int best = -1; long bestAt = 0;
        for (int i = 0; i < heats.size(); i++) {
            String[] h = heats.get(i);
            if (h[3].isEmpty() || "1".equals(h[2])) continue;
            long at = Long.parseLong(h[3]);
            if (now - at < 900000 && now - at > -60000 && at > bestAt) { best = i; bestAt = at; }
        }
        if (best >= 0 && heatS.getSelectedItemPosition() != best + 1 && !recorded.contains(heats.get(best)[0])) {
            heatS.setSelection(best + 1);
            statusV.setText("▶ Odstartovala " + heats.get(best)[1]);
        }
        String id = selHeat();
        if (id == null || recorded.contains(id)) { disarm(); return; }
        String[] h = null;
        for (String[] x : heats) if (x[0].equals(id)) h = x;
        if (h == null || h[3].isEmpty() || "1".equals(h[2])) { disarm(); return; }
        long at = Long.parseLong(h[3]), t0 = at + delay() * 1000L, t1 = t0 + dur() * 1000L;
        if (now < t0) { statusV.setText(String.format(Locale.US, "⏱ Natáčení za %d s · %s", (t0 - now + 999) / 1000, h[1])); return; }
        recorded.add(id);
        if (now >= t1) return;   // promeškáno
        if (startRec()) autoEnd = t1;
    }

    void disarm() { if (armed != null) { armed = null; if (cam != null) cam.setPre(0); } }

    /**
     * Podle dojezdů (0.20 i rozjížďky bez měření času – bez startu): předzáznam běží pořád, aplikace se každou sekundu ptá na rozjížďku
     * s nejnovějšími klepnutými dojezdy; s prvním dojezdem nové rozjížďky uloží video od předzáznamu a rozjížďku vybere.
     */
    void decideFin() {
        if (armed == null) { armed = "*"; if (cam.canPre()) cam.setPre(pre() + 6); }
        pingHeat(null);
        String sid = pSid;
        if (sid == null || pFirst < 0 || recorded.contains(sid)) {
            statusV.setText("⏱ Čeká na první dojezd" + (cam.canPre() ? " (předzáznam " + pre() + " s)" : ""));
            return;
        }
        recorded.add(sid);
        long now = nowS();
        if (now - pFirst > fmax() * 1000L) return;   // promeškáno (aplikace otevřená až po dojezdech)
        for (int i = 0; i < heats.size(); i++) if (heats.get(i)[0].equals(sid)) heatS.setSelection(i + 1);
        long fromWall = pFirst - Math.round(api.err >= 0 ? api.off : 0) - pre() * 1000L;
        if (startRec(cam.canPre() ? fromWall : 0)) { finSid = sid; autoEnd = pFirst + fmax() * 1000L; }
    }

    @Override
    protected void onResume() {
        super.onResume();
        immersive();
        if (cam == null) openCam();
    }

    @Override
    protected void onPause() {
        super.onPause();
        closeCam();
    }

    @Override
    protected void onDestroy() {
        super.onDestroy();
        if (dl != null) ((DisplayManager) getSystemService(Context.DISPLAY_SERVICE)).unregisterDisplayListener(dl);
    }

    @Override
    public void onBackPressed() {
        if (recording || busy) return;
        super.onBackPressed();
    }

    void status(final String s) { ui.post(new Runnable() { public void run() { statusV.setText(s); } }); }

    // ---------- rozjížďky a hodiny ----------

    void showClock() {
        clockV.setText(!api.loggedIn() ? "nepřihlášeno" : api.err < 0 ? "hodiny ?" : String.format(Locale.US, "hodiny ±%.0f ms", api.err));
    }

    void clock() {
        new Thread(new Runnable() {
            public void run() {
                try { api.syncClock(); } catch (Exception ignored) { }
                ui.post(new Runnable() { public void run() { showClock(); } });
            }
        }).start();
    }

    void loadHeats() {
        if (!api.loggedIn()) { fillHeats(); return; }
        new Thread(new Runnable() {
            public void run() {
                try {
                    final List<String[]> h = api.heats();
                    ui.post(new Runnable() { public void run() { heats.clear(); heats.addAll(h); fillHeats(); } });
                } catch (Api.Err e) {
                    if ("AUTH".equals(e.code) || "FORBIDDEN".equals(e.code)) api.logout();
                    status("Rozjížďky: " + e.getMessage());
                    ui.post(new Runnable() { public void run() { fillHeats(); showClock(); } });
                } catch (Exception e) { status("Rozjížďky: " + e.getMessage()); }
            }
        }).start();
    }

    void fillHeats() {
        String keep = selHeat();
        List<String> names = new ArrayList<String>();
        names.add(api.loggedIn() ? "– bez rozjížďky –" : "nepřihlášeno (přihlaste se na úvodní obrazovce)");
        int sel = 0, firstOpen = -1;
        for (int i = 0; i < heats.size(); i++) {
            String[] h = heats.get(i);
            names.add(("1".equals(h[2]) ? "✓ " : "") + h[1]);
            if (h[0].equals(keep)) sel = i + 1;
            if (firstOpen < 0 && !"1".equals(h[2])) firstOpen = i + 1;
        }
        ArrayAdapter<String> ad = new ArrayAdapter<String>(this, android.R.layout.simple_spinner_item, names) {
            @Override
            public View getView(int pos, View cv, ViewGroup parent) {
                TextView t = (TextView) super.getView(pos, cv, parent);
                t.setTextColor(Color.WHITE); t.setTextSize(17); t.setTypeface(Ui.display(CamActivity.this)); t.setShadowLayer(4, 0, 1, Color.BLACK);
                return t;
            }
        };
        ad.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        heatS.setAdapter(ad);
        heatS.setSelection(sel > 0 ? sel : Math.max(0, firstOpen));
    }

    String selHeat() {
        int i = heatS.getSelectedItemPosition();
        return i > 0 && i - 1 < heats.size() ? heats.get(i - 1)[0] : null;
    }

    // ---------- kamera a záznam ----------

    /**
     * 0.10: způsob náhledu (LiveCam.MODES) – ff_mode. Před spuštěním se zapíše ff_probe (commit); smaže se, až přijde 5 snímků náhledu.
     * Když se aplikace zasekne a uživatel ji zavře, při dalším otevření se ff_probe najde a zkusí se další způsob.
     */
    int mode() { return prefs.getInt("ff_mode", prefs.getBoolean("ff_tv", false) ? 1 : 0); }

    void nextMode(String msg) {
        prefs.edit().putInt("ff_mode", (mode() + 1) % LiveCam.MODES.length).remove("ff_probe").commit();
        closeCam();
        statusV.setText(msg + " Náhled: " + LiveCam.MODES[mode()] + ".");
        ui.postDelayed(new Runnable() { public void run() { if (cam == null && !isFinishing()) openCam(); } }, 800);
    }

    void previewOk(LiveCam c) {
        if (cam == c && c.previewFrames() >= 5 && prefs.contains("ff_probe")) prefs.edit().remove("ff_probe").apply();
    }

    void openCam() {
        armed = null;   // nová kamera – předzáznam znovu zapnout
        tvMode = mode() > 0;
        view.img = null; view.overlay = tvMode; view.ow = 0; view.oh = 0; view.msg = "Spouštím kameru…"; view.invalidate();
        tv.setVisibility(tvMode ? View.VISIBLE : View.GONE);
        if (tvMode && !tv.isAvailable()) { waitTv = true; return; }
        prefs.edit().putInt("ff_probe", mode()).commit();
        final LiveCam[] ref = new LiveCam[1];
        ref[0] = new LiveCam(this, o, mode(), tvMode ? tv.getSurfaceTexture() : null, new LiveCam.Cb() {
            public void snap(final Bitmap b) { ui.post(new Runnable() { public void run() { view.setImage(b); previewOk(ref[0]); } }); }
            public void state(String s) { status(s.equals("kamera běží") ? "" : s); }
            public void failed(final String msg) {
                ui.post(new Runnable() {
                    public void run() {
                        if (cam != ref[0]) return;
                        if (switched < 2 && !recording && !busy && ref[0].previewFrames() < 5) { switched++; nextMode("Kamera selhala (" + msg + ")."); return; }
                        statusV.setText("✗ " + msg);
                        recording = false; cam = null;
                        view.img = null; view.msg = "Kamera nejde"; view.invalidate();
                        recUi();
                    }
                });
            }
        });
        final LiveCam me = ref[0];
        cam = me;
        cam.zoom = prefs.getFloat("ff_zoom", 1);
        cam.open();
        zoomChips();
        recUi();
        // náhled se nerozběhl (zaseknutý telefon) → zkusit další způsob náhledu (nejvýš dvakrát)
        ui.postDelayed(new Runnable() {
            public void run() {
                if (cam != me || switched >= 2 || recording || busy) return;
                if (me.previewFrames() < 5) { switched++; nextMode("Náhled se zasekl – zkouším jiný způsob."); }
            }
        }, 4500);
    }

    void closeCam() {
        if (cam != null) cam.close();
        cam = null;
        recording = false;
        recUi();
    }

    void recUi() {
        view.locked = recording || busy;
        recBtn.setEnabled(cam != null && !busy);
        GradientDrawable bg = new GradientDrawable();
        bg.setShape(GradientDrawable.OVAL);
        bg.setColor(recording ? Color.rgb(220, 38, 38) : busy || cam == null ? Color.argb(160, 100, 116, 139) : Color.argb(200, 220, 38, 38));
        bg.setStroke(dp(4), Color.WHITE);
        recBtn.setBackground(bg);
        if (!recording) recBtn.setText(busy ? "…" : "⏺");
    }

    final Runnable tick = new Runnable() {
        public void run() {
            if (!recording) return;
            long ms = SystemClock.elapsedRealtime() - recT0;
            recBtn.setText(String.format(Locale.US, "⏹\n%d,%d s", ms / 1000, (ms % 1000) / 100));
            if (ms >= maxSec() * 1000L) { stopRec(); return; }
            ui.postDelayed(this, 100);
        }
    };

    File dir() { return Records.dir(this); }

    /** Otočení snímače (kolik stupňů po směru hodinových ručiček otočit obraz snímače do přirozené polohy telefonu). */
    int sensorDeg() {
        try {
            android.hardware.camera2.CameraManager cm = (android.hardware.camera2.CameraManager) getSystemService(CAMERA_SERVICE);
            Integer so = cm.getCameraCharacteristics(o.id).get(android.hardware.camera2.CameraCharacteristics.SENSOR_ORIENTATION);
            return so == null ? 0 : so;
        } catch (Throwable e) { return 0; }
    }

    /** Bod čáry (0–1) v obrazu náhledu → v obrazu videa otočeném o deg po směru hodinových ručiček. */
    static float[] rotPt(float x, float y, int deg) {
        switch (((deg % 360) + 360) % 360) {
            case 90: return new float[]{1 - y, x};
            case 180: return new float[]{1 - x, 1 - y};
            case 270: return new float[]{y, 1 - x};
            default: return new float[]{x, y};
        }
    }

    static String uid() {
        String al = "ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789";
        SecureRandom r = new SecureRandom();
        StringBuilder sb = new StringBuilder("app-");
        for (int i = 0; i < 20; i++) sb.append(al.charAt(r.nextInt(al.length())));
        return sb.toString();
    }

    boolean startRec() { return startRec(0); }

    /** fromWall > 0: video začne předzáznamem od tohoto času (hodiny telefonu). */
    boolean startRec(long fromWall) {
        if (cam == null || busy || recording) return false;
        if (!cam.ready()) { statusV.setText("Kamera se ještě připravuje…"); return false; }
        float[] l = view.line;
        if (Math.hypot(l[2] - l[0], l[3] - l[1]) < 0.05) { statusV.setText("Cílová čára je příliš krátká."); return false; }
        curUid = uid();
        recRot = view.rot;
        try { cam.startRec(new File(dir(), curUid + ".mp4").getAbsolutePath(), (sensorDeg() + view.rot) % 360, fromWall); }
        catch (Exception e) { statusV.setText("✗ Záznam nejde spustit: " + e.getMessage()); return false; }
        recording = true;
        autoEnd = 0;
        zoomPanel.setVisibility(View.GONE);
        String hid = selHeat();
        if (hid != null) recorded.add(hid);
        recT0 = SystemClock.elapsedRealtime() - (fromWall > 0 ? Math.max(0, Math.min(15000, System.currentTimeMillis() - fromWall)) : 0);
        statusV.setText((fromWall > 0 ? "● Natáčím od předzáznamu" : "● Natáčím") + " (nejvýš " + maxSec() + " s)" + (cam.mode == 2 ? " – náhled při natáčení stojí" : ""));
        stripBox.setVisibility(View.GONE);
        recUi();
        ui.post(tick);
        return true;
    }

    void stopRec() {
        if (!recording || cam == null) return;
        recording = false;
        finSid = null;
        autoEnd = 0;
        busy = true;
        recUi();
        final LiveCam c = cam;
        final float[] line = view.line.clone();
        final String heat = selHeat(), uid = curUid;
        final long stopEr = SystemClock.elapsedRealtimeNanos(), stopNt = System.nanoTime();
        new Thread(new Runnable() {
            public void run() {
                try { process(c, line, heat, uid, stopEr, stopNt); }
                catch (final Exception e) { status("✗ " + e.getMessage()); }
                ui.post(new Runnable() { public void run() { busy = false; recUi(); } });
            }
        }).start();
    }

    /** Po ⏹: uzavřít MP4, složit pás z každého snímku, převést časy na serverové, odeslat. */
    void process(LiveCam c, float[] line, String heat, String uid, long stopEr, long stopNt) throws Exception {
        long[] pts = c.stopRec();
        if (pts.length < 10) throw new Exception("Záznam je příliš krátký (" + pts.length + " snímků).");
        if (!c.hasLive()) throw new Exception("Kamera ještě neposlala náhled.");
        status("Skládám pás… 0 %");
        int iw = c.imgW(), ih = c.imgH();
        int n = (int) Math.max(64, Math.min(720, Math.round(Math.hypot((line[2] - line[0]) * iw, (line[3] - line[1]) * ih))));
        n = Math.min(n, Math.max(64, 6_000_000 / pts.length));   // paměť: pás nejvýš ~6 Mpx (dlouhý záznam = nižší pás)
        long t0 = SystemClock.elapsedRealtime();
        LineGl g = StripMaker.make(c.file, c.o.size.getWidth(), c.o.size.getHeight(), line, n, pts.length, c.liveMatrix(), new StripMaker.Progress() {
            public void at(int done, int tot) { status("Skládám pás… " + Math.min(99, done * 100 / Math.max(1, tot)) + " %"); }
        });
        double took = (SystemClock.elapsedRealtime() - t0) / 1000.0;
        Bitmap bm;
        long[] dec;
        try { bm = g.bitmap(); dec = g.times(); } finally { g.release(); }
        if (bm == null || dec.length < 10) throw new Exception("Pás se nepodařilo složit (" + dec.length + " snímků).");
        int W = Math.min(bm.getWidth(), dec.length);
        if (W < bm.getWidth()) bm = Bitmap.createBitmap(bm, 0, 0, W, bm.getHeight());
        // časy snímků: dekodér může časy posunout – srovnat na časy z kodéru (µs)
        long[] sp = pts.clone();
        Arrays.sort(sp);
        long offNs = sp[0] * 1000L - dec[0];
        long lastNs = dec[W - 1] + offNs;
        String warn = "";
        long dEr = stopEr - lastNs, dNt = stopNt - lastNs;
        double[] wall = new double[W];
        if (c.realtime ? (dEr >= 0 && dEr < 5_000_000_000L) : (dNt >= 0 && dNt < 5_000_000_000L)) {
            for (int i = 0; i < W; i++) wall[i] = c.wallMs(dec[i] + offNs);
        } else {   // neznámý základ času snímků: poslední snímek ≈ 50 ms před ⏹
            double stopWall = c.recStartWall + (stopEr - c.recStartEr) / 1e6;
            for (int i = 0; i < W; i++) wall[i] = stopWall - 50 - (lastNs - (dec[i] + offNs)) / 1e6;
            warn = " · ⚠ čas odhadnut (±0,1 s)";
        }
        double off = api.err >= 0 ? api.off : 0;
        long started = Math.round(wall[0] + off);
        JSONArray fr = new JSONArray();
        for (int i = 0; i < W; i++) fr.put(Math.round(wall[i] + off - started) / 1000.0);
        long ended = started + Math.round(wall[W - 1] - wall[0]);
        double fps = (W - 1) / Math.max(0.001, (wall[W - 1] - wall[0]) / 1000.0);
        // 0.9: průjezdy čárou → značky foto finiše
        status("Hledám průjezdy…");
        int[] xs = Crossings.find(bm, fps);
        JSONArray evs = new JSONArray();
        for (int x : xs) evs.put(Math.round(wall[x] + off));
        byte[] jpg = jpeg(bm);
        final Bitmap show = xs.length > 0 ? Crossings.marked(bm, xs) : bm;
        // 0.13: telefon snímá výrazně pomaleji, než slibuje (LG G8: 60 místo 240) → upozornit a zapamatovat k volbě kamery
        prefs.edit().putInt("ff_meas_" + o.label, (int) Math.round(fps)).apply();
        final String slow = fps < o.fps * 0.6 ? String.format(Locale.US, "⚠ Telefon snímá jen %.0f snímků/s (místo %d) – pro foto finiš použijte zpomalené video "
                + "z Fotoaparátu a nahrajte ho v administraci (📹 Videa z cíle → ⬆ Nahrát video).%n", fps, o.fps) : "";
        final String info = slow + String.format(Locale.US, "%d průjezdů · %d snímků · %.0f snímků/s · složeno za %.1f s · %d KB%s", xs.length, W, fps, took, jpg.length / 1024, warn)
                + (api.err < 0 ? " · ⚠ hodiny neověřené" : "") + " · klepnutím skrýt";
        ui.post(new Runnable() { public void run() {
            stripV.setImageBitmap(show); infoV.setText(info); stripBox.setVisibility(View.VISIBLE);
            if (!slow.isEmpty()) android.widget.Toast.makeText(CamActivity.this, slow.trim(), android.widget.Toast.LENGTH_LONG).show();
        } });
        String dev = "📱 " + Build.MANUFACTURER + " " + Build.MODEL;
        JSONObject clip = new JSONObject()
                .put("uid", uid).put("device", dev.substring(0, Math.min(60, dev.length())))
                .put("started_at", started).put("ended_at", ended).put("frames", fr).put("fps", (int) Math.round(Math.min(1000, fps)))
                .put("width", c.o.size.getWidth()).put("height", c.o.size.getHeight()).put("events", evs)
                .put("line", lineJson(line, recRot)).put("lrot", (sensorDeg() + recRot) % 360);   // 0.16: čára je v poloze otočeného videa
        JSONObject args = new JSONObject().put("clip", clip).put("mime", "image/jpeg").put("b64", Base64.encodeToString(jpg, Base64.NO_WRAP));
        if (heat != null) args.put("start_id", heat);
        // 0.14: časy snímků ve videu (snímky videa = sloupce pásu) pro pozdější nahrání videa
        JSONArray vt = new JSONArray();
        for (int i = 0; i < W; i++) vt.put(Math.round((dec[i] - dec[0]) / 1e5) / 1e4);
        // 0.15: pás a klip zůstávají v telefonu – seznam 🗂 Záznamy ho odešle kdykoli později (i k jiné rozjížďce)
        String hl = "";
        if (heat != null) for (String[] h : heats) if (h[0].equals(heat)) hl = h[1];
        try { java.io.FileOutputStream fo = new java.io.FileOutputStream(new File(dir(), uid + ".jpg")); try { fo.write(jpg); } finally { fo.close(); } } catch (Exception ignored) { }
        VideoUp.write(dir(), uid, new JSONObject().put("uid", uid).put("started_at", started).put("ended_at", ended).put("fps", (int) Math.round(fps))
                .put("frames", W).put("events", xs.length).put("heat", heat == null ? JSONObject.NULL : heat).put("heat_name", hl).put("vt", vt).put("sent", false).put("video", false)
                .put("race_id", api.loggedIn() ? api.raceId : "").put("race_name", api.loggedIn() ? api.raceName : "").put("clip", clip)
                .put("size", new File(dir(), uid + ".mp4").length()).put("rot", (sensorDeg() + recRot) % 360).put("w", c.o.size.getWidth()).put("h", c.o.size.getHeight()));
        showVid(null);
        Finish.Store.pending = args;
        Finish.Store.pendingInfo = new java.text.SimpleDateFormat("HH:mm:ss", Locale.US).format(new java.util.Date(started));
        prune();
        sendPending(api, this);
    }

    /** Čára v souřadnicích přehrávaného videa (otočeného jako náhled při natáčení) – pro čáru přes video v administraci. */
    static JSONObject lineJson(float[] l, int rot) throws Exception {
        float[] a = rotPt(l[0], l[1], rot), b = rotPt(l[2], l[3], rot);
        return new JSONObject().put("ax", a[0]).put("ay", a[1]).put("bx", b[0]).put("by", b[1]);
    }

    /** JPEG nejvýš MAX_JPG: nižší kvalita, pak nižší pás. */
    static byte[] jpeg(Bitmap bm) {
        Bitmap b = bm;
        for (int round = 0; round < 6; round++) {
            for (int q = 88; q >= 50; q -= 12) {
                ByteArrayOutputStream bo = new ByteArrayOutputStream();
                b.compress(Bitmap.CompressFormat.JPEG, q, bo);
                if (bo.size() <= MAX_JPG) return bo.toByteArray();
            }
            b = Bitmap.createScaledBitmap(b, b.getWidth(), Math.max(32, (int) (b.getHeight() * 0.75)), true);
        }
        ByteArrayOutputStream bo = new ByteArrayOutputStream();
        b.compress(Bitmap.CompressFormat.JPEG, 40, bo);
        return bo.toByteArray();
    }

    /** Odeslání neodeslaného pásu (z kamery i po přihlášení na úvodní obrazovce); act = kamera pro hlášení stavu, nebo null. */
    static void sendPending(final Api api, final CamActivity act) {
        final JSONObject args = Finish.Store.pending;
        if (args == null) return;
        if (!api.loggedIn()) {
            if (act != null) { act.status("Pás je hotový – pro odeslání se přihlaste PINem (úvodní obrazovka)."); act.showRetry(true); }
            return;
        }
        if (act != null) act.status("Odesílám pás…");
        new Thread(new Runnable() {
            public void run() {
                try {
                    if (api.err < 0 || SystemClock.elapsedRealtime() - api.syncedAt > 600000) { try { api.syncClock(); } catch (Exception ignored) { } }
                    args.put("race_id", api.raceId);
                    JSONObject r = (JSONObject) api.call("camAppStrip", args, 120000);
                    String h = r.optString("heat", "");
                    if (Finish.Store.pending == args) Finish.Store.pending = null;
                    String uid = args.getJSONObject("clip").getString("uid");
                    if (act != null) {
                        JSONObject m = VideoUp.read(act.dir(), uid);
                        m.put("sent", true).put("heat_label", h);
                        VideoUp.write(act.dir(), uid, m);
                        act.status("✓ Odesláno" + (h.isEmpty() ? " – spárujte v administraci" : " k rozjížďce " + h)); act.showRetry(false); act.showVid(uid);
                    }
                } catch (Api.Err e) {
                    if ("AUTH".equals(e.code)) api.logout();
                    if (act != null) { act.status("AUTH".equals(e.code) ? "✗ Přihlášení vypršelo – přihlaste se znovu, pás se pak odešle." : "✗ Odeslání: " + e.getMessage()); act.showRetry(true); }
                } catch (Exception e) {
                    if (act != null) { act.status("✗ Odeslání: " + e.getMessage()); act.showRetry(true); }
                }
            }
        }).start();
    }

    /** 0.14: tlačítko ⬆ Nahrát video u posledního odeslaného pásu (uid = null skryje). */
    void showVid(final String uid) {
        vidUid = uid;
        final File f = uid == null ? null : new File(dir(), uid + ".mp4");
        ui.post(new Runnable() { public void run() {
            boolean on = f != null && f.isFile() && !VideoUp.read(dir(), uid).optBoolean("video");
            vidBtn.setText(on ? "⬆ Nahrát video (" + VideoUp.mb(f.length()) + " MB)" : "⬆ Nahrát video");
            vidBtn.setEnabled(true);
            vidBtn.setVisibility(on ? View.VISIBLE : View.GONE);
        } });
    }

    /** Na mobilních datech se nejdřív zeptat (video má desítky MB). */
    void askVideo(final String uid) {
        File f = new File(dir(), uid + ".mp4");
        if (!VideoUp.metered(this)) { upVideo(uid); return; }
        new android.app.AlertDialog.Builder(this).setTitle("Nahrát video přes mobilní data?")
                .setMessage("Video má " + VideoUp.mb(f.length()) + " MB a telefon není na Wi-Fi.")
                .setPositiveButton("Nahrát", new android.content.DialogInterface.OnClickListener() { public void onClick(android.content.DialogInterface d, int w) { upVideo(uid); } })
                .setNegativeButton("Zrušit", null).show();
    }

    void upVideo(final String uid) {
        if (!api.loggedIn()) { status("Pro nahrání videa se přihlaste PINem (úvodní obrazovka)."); return; }
        vidBtn.setEnabled(false);
        new Thread(new Runnable() {
            public void run() {
                try {
                    VideoUp.upload(api, dir(), uid, new VideoUp.Progress() {
                        public void at(long done, long total) { status("⬆ Nahrávám video… " + (done * 100 / Math.max(1, total)) + " % (" + VideoUp.mb(done) + " / " + VideoUp.mb(total) + " MB)"); }
                    });
                    status("✓ Video je na serveru – v časomíře i administraci jde přehrát s foto finišem.");
                    showVid(uid);
                } catch (Api.Err e) {
                    if ("AUTH".equals(e.code)) api.logout();
                    status("AUTH".equals(e.code) ? "✗ Přihlášení vypršelo – přihlaste se znovu a nahrajte video." : "✗ Video: " + e.getMessage() + " – zkuste znovu (naváže).");
                    ui.post(new Runnable() { public void run() { vidBtn.setEnabled(true); } });
                } catch (Exception e) {
                    status("✗ Video: " + e.getMessage() + " – zkuste znovu (naváže).");
                    ui.post(new Runnable() { public void run() { vidBtn.setEnabled(true); } });
                }
            }
        }).start();
    }

    void showRetry(final boolean on) { ui.post(new Runnable() { public void run() { retryBtn.setVisibility(on ? View.VISIBLE : View.GONE); } }); }

    /** 0.15: nejvýš Records.KEEP záznamů – nejdřív se mažou ty s videem už na serveru. */
    void prune() { Records.prune(this); }
}
