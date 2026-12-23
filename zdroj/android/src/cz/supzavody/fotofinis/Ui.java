package cz.supzavody.fotofinis;

import android.app.Activity;
import android.content.Context;
import android.content.res.Configuration;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.graphics.drawable.StateListDrawable;
import android.util.TypedValue;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.widget.Button;
import android.widget.LinearLayout;
import android.widget.TextView;

/**
 * 0.18 (2.9.77): vzhled jako web závodů – černá hlavička, ostré hrany, písmo Barlow Condensed (nadpisy, tlačítka) a JetBrains Mono (časy),
 * zvýraznění #8ad8ff; světlý / tmavý motiv podle systému (barvy jako web/shared/tokens.css). Písma jsou v assets/fonts (OFL).
 */
final class Ui {
    static final int HL = 0xff8ad8ff, BRAND = 0xff000000;
    private static Typeface disp, mono;

    static boolean dark(Context c) { return (c.getResources().getConfiguration().uiMode & Configuration.UI_MODE_NIGHT_MASK) == Configuration.UI_MODE_NIGHT_YES; }

    /** Před super.onCreate: systémové prvky (výběry, dialogy, zaškrtávátka) v barvách motivu, stavová lišta černá. */
    static void theme(Activity a) {
        a.setTheme(dark(a) ? android.R.style.Theme_Material_NoActionBar : android.R.style.Theme_Material_Light_NoActionBar);
        a.getWindow().setStatusBarColor(BRAND);
    }

    static int bg(Context c) { return dark(c) ? 0xff000000 : 0xfff4f5f5; }
    static int surface(Context c) { return dark(c) ? 0xff121616 : 0xffffffff; }
    static int ink(Context c) { return dark(c) ? 0xffffffff : 0xff000000; }
    static int muted(Context c) { return dark(c) ? 0xffa9b2b4 : 0xff5c6466; }
    static int line(Context c) { return dark(c) ? 0xff2a3133 : 0xffe1e4e4; }
    static int good(Context c) { return dark(c) ? 0xff5fd39a : 0xff18794e; }
    static int warn(Context c) { return dark(c) ? 0xfff2b45a : 0xffb45309; }
    static int bad(Context c) { return dark(c) ? 0xfff2827a : 0xffb42318; }
    static int link(Context c) { return dark(c) ? 0xff8ad8ff : 0xff0a6a96; }

    static Typeface display(Context c) {
        if (disp == null) try { disp = Typeface.createFromAsset(c.getAssets(), "fonts/barlow-600.ttf"); } catch (Throwable e) { disp = Typeface.DEFAULT_BOLD; }
        return disp;
    }

    static Typeface mono(Context c) {
        if (mono == null) try { mono = Typeface.createFromAsset(c.getAssets(), "fonts/mono-500.ttf"); } catch (Throwable e) { mono = Typeface.MONOSPACE; }
        return mono;
    }

    static int dp(Context c, float v) { return (int) TypedValue.applyDimension(TypedValue.COMPLEX_UNIT_DIP, v, c.getResources().getDisplayMetrics()); }

    static GradientDrawable rect(int fill, int stroke, int strokePx) {
        GradientDrawable g = new GradientDrawable();
        g.setColor(fill);
        if (strokePx > 0) g.setStroke(strokePx, stroke);
        return g;
    }

    /** Pozadí tlačítka se stisknutým stavem (tmavší / světlejší). */
    static StateListDrawable press(int fill, int pressed, int stroke, int strokePx) {
        StateListDrawable s = new StateListDrawable();
        s.addState(new int[]{android.R.attr.state_pressed}, rect(pressed, stroke, strokePx));
        s.addState(new int[]{}, rect(fill, stroke, strokePx));
        return s;
    }

    static TextView text(Context c, LinearLayout p, String s, float sp) {
        TextView t = new TextView(c);
        t.setText(s); t.setTextSize(sp); t.setTextColor(ink(c));
        if (p != null) p.addView(t);
        return t;
    }

    /** Nadpis velkým písmem Barlow. */
    static TextView title(Context c, LinearLayout p, String s, float sp) {
        TextView t = text(c, p, s, sp);
        t.setTypeface(display(c));
        return t;
    }

    /** Popisek oddílu: ZÁVOD, KAMERA… */
    static TextView section(Context c, LinearLayout p, String s) {
        TextView t = text(c, p, s.toUpperCase(), 14);
        t.setTypeface(display(c)); t.setLetterSpacing(0.06f); t.setTextColor(muted(c));
        t.setPadding(0, dp(c, 16), 0, dp(c, 6));
        return t;
    }

    /** Karta: plocha s tenkým okrajem, ostré hrany. */
    static LinearLayout card(Context c, LinearLayout p) {
        LinearLayout l = new LinearLayout(c);
        l.setOrientation(LinearLayout.VERTICAL);
        l.setBackground(rect(surface(c), line(c), dp(c, 1)));
        l.setPadding(dp(c, 14), dp(c, 12), dp(c, 14), dp(c, 12));
        if (p != null) p.addView(l, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));
        return l;
    }

    private static Button btn(Context c, LinearLayout p, String s, View.OnClickListener l) {
        Button b = new Button(c);
        b.setText(s.toUpperCase()); b.setAllCaps(false); b.setTypeface(display(c)); b.setLetterSpacing(0.04f);
        b.setStateListAnimator(null); b.setElevation(0);
        b.setOnClickListener(l);
        if (p != null) p.addView(b, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));
        return b;
    }

    /** Hlavní tlačítko: světle modré, černé písmo. */
    static Button primary(Context c, LinearLayout p, String s, View.OnClickListener l) {
        Button b = btn(c, p, s, l);
        b.setTextSize(21); b.setTextColor(0xff000000);
        b.setBackground(press(HL, 0xff5cc4f2, 0, 0));
        b.setMinHeight(dp(c, 60));
        return b;
    }

    /** Vedlejší tlačítko: obrys v barvě textu. */
    static Button outline(Context c, LinearLayout p, String s, View.OnClickListener l) {
        Button b = btn(c, p, s, l);
        b.setTextSize(16); b.setTextColor(ink(c));
        b.setBackground(press(0x00000000, dark(c) ? 0x33ffffff : 0x14000000, ink(c), dp(c, 1)));
        b.setMinHeight(dp(c, 44)); b.setMinimumHeight(dp(c, 44));
        return b;
    }

    /** Černá hlavička: název velkým písmem Barlow, vpravo drobně verze nebo tlačítko. */
    static LinearLayout header(Context c, String title, String right, View.OnClickListener back) {
        LinearLayout h = new LinearLayout(c);
        h.setOrientation(LinearLayout.HORIZONTAL);
        h.setGravity(Gravity.CENTER_VERTICAL);
        h.setBackgroundColor(BRAND);
        h.setPadding(dp(c, back != null ? 4 : 16), dp(c, 10), dp(c, 16), dp(c, 10));
        if (back != null) {
            TextView b = new TextView(c);
            b.setText("←"); b.setTextSize(22); b.setTextColor(Color.WHITE); b.setGravity(Gravity.CENTER);
            b.setOnClickListener(back);
            h.addView(b, new LinearLayout.LayoutParams(dp(c, 44), dp(c, 40)));
        }
        TextView t = new TextView(c);
        t.setText(title.toUpperCase()); t.setTextSize(22); t.setTextColor(Color.WHITE); t.setTypeface(display(c)); t.setLetterSpacing(0.05f);
        h.addView(t, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
        if (right != null) {
            TextView r = new TextView(c);
            r.setText(right); r.setTextSize(12); r.setTextColor(0xffa9b2b4); r.setTypeface(mono(c));
            h.addView(r);
        }
        return h;
    }

    /** Tenký oddělovač v kartě. */
    static void sep(Context c, LinearLayout p) {
        View v = new View(c);
        v.setBackgroundColor(line(c));
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 1);
        lp.setMargins(0, dp(c, 10), 0, dp(c, 10));
        p.addView(v, lp);
    }
}
