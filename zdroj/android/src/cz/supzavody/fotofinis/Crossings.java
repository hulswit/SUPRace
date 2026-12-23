package cz.supzavody.fotofinis;

import android.graphics.Bitmap;
import android.graphics.Canvas;
import android.graphics.Color;
import android.graphics.Paint;

import java.util.ArrayList;
import java.util.Arrays;
import java.util.Collections;
import java.util.Comparator;
import java.util.List;

/**
 * 0.9: průjezdy v pásu foto finiše (stejně jako stripCrossings v administraci, 0.21.56): pozadí = medián barvy každého řádku přes celý pás,
 * popředí = body, které se od něj výrazně liší; souvislé oblasti popředí → průjezd, čas = první sloupec oblasti (špička, která čáru protla první).
 */
class Crossings {
    static int[] find(Bitmap bm, double fps) {
        int W = bm.getWidth(), Hn = bm.getHeight();
        int f = Math.max(1, (int) Math.ceil(Hn / 180.0)), Hr = Math.max(1, Hn / f);
        Bitmap sm = Hr == Hn ? bm : Bitmap.createScaledBitmap(bm, W, Hr, true);
        int[] px = new int[W * Hr];
        sm.getPixels(px, 0, W, 0, 0, W, Hr);
        int[] med = new int[Hr * 3];
        int[] tmp = new int[W];
        for (int y = 0; y < Hr; y++) for (int ch = 0; ch < 3; ch++) {
            int sh = 16 - ch * 8;
            for (int i = 0; i < W; i++) tmp[i] = (px[y * W + i] >> sh) & 0xff;
            int[] so = tmp.clone();
            Arrays.sort(so);
            med[y * 3 + ch] = so[W >> 1];
        }
        byte[] fg = new byte[W * Hr];
        for (int y = 0; y < Hr; y++) for (int i = 0; i < W; i++) {
            int p = px[y * W + i];
            int d = Math.abs(((p >> 16) & 0xff) - med[y * 3]) + Math.abs(((p >> 8) & 0xff) - med[y * 3 + 1]) + Math.abs((p & 0xff) - med[y * 3 + 2]);
            if (d > 80) fg[y * W + i] = 1;
        }
        int[] lab = new int[W * Hr];
        List<int[]> comps = new ArrayList<int[]>();   // {x0, x1, y0, y1, n}
        int[] st = new int[W * Hr];
        for (int p0 = 0; p0 < fg.length; p0++) {
            if (fg[p0] == 0 || lab[p0] != 0) continue;
            int[] c = {W, 0, Hr, 0, 0};
            int id = comps.size() + 1, sp = 0;
            lab[p0] = id; st[sp++] = p0;
            while (sp > 0) {
                int p = st[--sp], i = p % W, y = p / W;
                c[4]++;
                if (i < c[0]) c[0] = i; if (i > c[1]) c[1] = i; if (y < c[2]) c[2] = y; if (y > c[3]) c[3] = y;
                if (i > 0 && fg[p - 1] != 0 && lab[p - 1] == 0) { lab[p - 1] = id; st[sp++] = p - 1; }
                if (i < W - 1 && fg[p + 1] != 0 && lab[p + 1] == 0) { lab[p + 1] = id; st[sp++] = p + 1; }
                if (y > 0 && fg[p - W] != 0 && lab[p - W] == 0) { lab[p - W] = id; st[sp++] = p - W; }
                if (y < Hr - 1 && fg[p + W] != 0 && lab[p + W] == 0) { lab[p + W] = id; st[sp++] = p + W; }
            }
            comps.add(c);
        }
        int minW = Math.max(2, (int) Math.round(fps * 0.1)), minN = Math.max(6, (int) Math.round(minW * Hr * 0.02));
        List<int[]> cs = new ArrayList<int[]>();
        for (int[] k : comps) if (k[4] >= minN && k[1] - k[0] + 1 >= minW && k[1] - k[0] < W * 0.6) cs.add(k);   // drobné odlesky a celý pás pryč
        Collections.sort(cs, new Comparator<int[]>() { public int compare(int[] a, int[] b) { return a[0] - b[0]; } });
        List<int[]> out = new ArrayList<int[]>();
        for (int[] k : cs) {   // části jednoho závodníka (prkno, tělo, pádlo) → jedna oblast
            int[] m = null;
            for (int[] o : out) if (k[0] <= o[1] && k[1] >= o[0] && k[2] <= o[3] + 6 && k[3] >= o[2] - 6) { m = o; break; }
            if (m != null) { m[0] = Math.min(m[0], k[0]); m[1] = Math.max(m[1], k[1]); m[2] = Math.min(m[2], k[2]); m[3] = Math.max(m[3], k[3]); }
            else out.add(k.clone());
        }
        int[] r = new int[out.size()];
        for (int i = 0; i < r.length; i++) r[i] = out.get(i)[0];
        Arrays.sort(r);
        return r;
    }

    /** Kopie pásu se značkami průjezdů (červené čáry) – jen pro zobrazení v telefonu. */
    static Bitmap marked(Bitmap bm, int[] cols) {
        Bitmap b = bm.copy(Bitmap.Config.ARGB_8888, true);
        Canvas c = new Canvas(b);
        Paint ln = new Paint(); ln.setColor(Color.rgb(239, 68, 68)); ln.setStrokeWidth(Math.max(3, b.getWidth() / 300f));
        for (int x : cols) c.drawLine(x, 0, x, b.getHeight(), ln);
        return b;
    }
}
