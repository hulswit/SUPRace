package cz.supzavody.fotofinis;

import android.content.Context;
import android.graphics.Bitmap;
import android.graphics.Canvas;
import android.graphics.Color;
import android.graphics.Matrix;
import android.graphics.Paint;
import android.graphics.RectF;
import android.view.MotionEvent;
import android.view.ScaleGestureDetector;
import android.view.View;

/**
 * 0.6: náhled kamery (obrázky z LiveGl) s cílovou čárou A–B. Čára se ukládá v souřadnicích obrazu (0–1, y dolů) – stejných, ve kterých se
 * skládá pás. Obraz jde otočit po 90° (rot) jen pro zobrazení, když telefon na stativu leží jinak než obraz; dotyky se přepočítají zpět.
 */
class LineView extends View {
    Bitmap img;
    int rot;   // 0, 90, 180, 270 (po směru hodin)
    /** ax, ay, bx, by v souřadnicích obrazu. */
    final float[] line = {0.5f, 0.12f, 0.5f, 0.88f};
    final Paint pLine = new Paint(Paint.ANTI_ALIAS_FLAG), pBand = new Paint(Paint.ANTI_ALIAS_FLAG), pDot = new Paint(Paint.ANTI_ALIAS_FLAG), pTxt = new Paint(Paint.ANTI_ALIAS_FLAG);
    final RectF box = new RectF();
    int drag = -1;
    float dx0, dy0;
    final float[] l0 = new float[4];
    Runnable onChange;
    boolean locked;
    String msg = "Kamera je vypnutá";
    /** 0.7: přes celou plochu (kamera přes celou obrazovku) – obraz se vejde dovnitř. */
    boolean fill;
    /** 0.8: obraz kreslí TextureView pod tímto pohledem – tady jen čára; ow × oh = rozměry obrazu (poměr stran). */
    boolean overlay;
    int ow, oh;

    /** 0.9: zoom dvěma prsty – násobek změny. */
    interface Pinch { void by(float f); }
    Pinch pinch;
    final ScaleGestureDetector sg;

    LineView(Context c) {
        super(c);
        sg = new ScaleGestureDetector(c, new ScaleGestureDetector.SimpleOnScaleGestureListener() {
            @Override
            public boolean onScale(ScaleGestureDetector d) { if (pinch != null && !locked) pinch.by(d.getScaleFactor()); return true; }
        });
        pLine.setColor(Color.rgb(6, 182, 212)); pLine.setStrokeWidth(5); pLine.setStrokeCap(Paint.Cap.ROUND);
        pBand.setColor(Color.argb(60, 6, 182, 212)); pBand.setStrokeWidth(28); pBand.setStrokeCap(Paint.Cap.ROUND);
        pDot.setColor(Color.rgb(15, 23, 42));
        pTxt.setColor(Color.WHITE); pTxt.setTextAlign(Paint.Align.CENTER); pTxt.setFakeBoldText(true);
    }

    void setImage(Bitmap b) { img = b; invalidate(); }

    /** Rozměry obrazu po otočení pro zobrazení. */
    float iw() { int w = img != null ? img.getWidth() : overlay && ow > 0 ? ow : 16, h = img != null ? img.getHeight() : overlay && oh > 0 ? oh : 9; return rot % 180 == 0 ? w : h; }
    float ih() { int w = img != null ? img.getWidth() : overlay && ow > 0 ? ow : 16, h = img != null ? img.getHeight() : overlay && oh > 0 ? oh : 9; return rot % 180 == 0 ? h : w; }
    boolean shown() { return img != null || (overlay && ow > 0); }

    @Override
    protected void onMeasure(int ws, int hs) {
        if (fill) { setMeasuredDimension(MeasureSpec.getSize(ws), MeasureSpec.getSize(hs)); return; }
        int w = MeasureSpec.getSize(ws);
        int h = Math.round(w * ih() / iw());
        h = Math.min(h, Math.round(getResources().getDisplayMetrics().heightPixels * 0.55f));
        setMeasuredDimension(w, h);
    }

    void relayout() { requestLayout(); invalidate(); }

    /** obraz (x, y) → zobrazení (0–1) podle otočení */
    float[] toView(float x, float y) {
        switch (rot) {
            case 90: return new float[]{1 - y, x};
            case 180: return new float[]{1 - x, 1 - y};
            case 270: return new float[]{y, 1 - x};
            default: return new float[]{x, y};
        }
    }

    float[] fromView(float u, float v) {
        switch (rot) {
            case 90: return new float[]{v, 1 - u};
            case 180: return new float[]{1 - u, 1 - v};
            case 270: return new float[]{1 - v, u};
            default: return new float[]{u, v};
        }
    }

    @Override
    protected void onDraw(Canvas c) {
        if (!overlay) c.drawColor(Color.rgb(15, 23, 42));
        float W = getWidth(), H = getHeight(), k = Math.min(W / iw(), H / ih());
        float bw = iw() * k, bh = ih() * k, ox = (W - bw) / 2, oy = (H - bh) / 2;
        box.set(ox, oy, ox + bw, oy + bh);
        if (img != null) {
            Matrix m = new Matrix();
            m.postTranslate(-img.getWidth() / 2f, -img.getHeight() / 2f);
            m.postRotate(rot);
            float s = rot % 180 == 0 ? bw / img.getWidth() : bw / img.getHeight();
            m.postScale(s, s);
            m.postTranslate(ox + bw / 2, oy + bh / 2);
            c.drawBitmap(img, m, null);
        } else if (!shown()) {
            pTxt.setTextSize(36);
            c.drawText(msg, W / 2, H / 2, pTxt);
            return;
        }
        float[] a = toView(line[0], line[1]), b = toView(line[2], line[3]);
        float ax = ox + a[0] * bw, ay = oy + a[1] * bh, bx = ox + b[0] * bw, by = oy + b[1] * bh;
        c.drawLine(ax, ay, bx, by, pBand);
        c.drawLine(ax, ay, bx, by, pLine);
        float r = Math.max(22, bw / 28);
        pTxt.setTextSize(r);
        for (int i = 0; i < 2; i++) {
            float x = i == 0 ? ax : bx, y = i == 0 ? ay : by;
            c.drawCircle(x, y, r, pDot);
            c.drawCircle(x, y, r, pLine);
            c.drawText(i == 0 ? "A" : "B", x, y + r * 0.35f, pTxt);
        }
    }

    @Override
    public boolean onTouchEvent(MotionEvent e) {
        if (pinch != null) {
            sg.onTouchEvent(e);
            if (e.getPointerCount() > 1 || sg.isInProgress()) {   // dva prsty = zoom, čára se nehýbe
                if (drag >= 0) { System.arraycopy(l0, 0, line, 0, 4); drag = -1; invalidate(); }
                return true;
            }
        }
        if (!shown() || locked || box.width() <= 0) return false;
        float u = (e.getX() - box.left) / box.width(), v = (e.getY() - box.top) / box.height();
        float[] p = fromView(Math.max(0.01f, Math.min(0.99f, u)), Math.max(0.01f, Math.min(0.99f, v)));
        switch (e.getActionMasked()) {
            case MotionEvent.ACTION_DOWN: {
                float[] a = toView(line[0], line[1]), b = toView(line[2], line[3]);
                float da = (float) Math.hypot(u - a[0], v - a[1]), db = (float) Math.hypot(u - b[0], v - b[1]);
                drag = da < 0.09f && da <= db ? 0 : db < 0.09f ? 1 : 2;
                dx0 = p[0]; dy0 = p[1];
                System.arraycopy(line, 0, l0, 0, 4);
                getParent().requestDisallowInterceptTouchEvent(true);
                return true;
            }
            case MotionEvent.ACTION_MOVE:
                if (drag == 0) { line[0] = p[0]; line[1] = p[1]; }
                else if (drag == 1) { line[2] = p[0]; line[3] = p[1]; }
                else if (drag == 2) {
                    float ddx = p[0] - dx0, ddy = p[1] - dy0;
                    for (int i = 0; i < 4; i += 2) { line[i] = clamp(l0[i] + ddx); line[i + 1] = clamp(l0[i + 1] + ddy); }
                }
                invalidate();
                return true;
            case MotionEvent.ACTION_UP:
            case MotionEvent.ACTION_CANCEL:
                drag = -1;
                if (onChange != null) onChange.run();
                return true;
        }
        return false;
    }

    static float clamp(float v) { return Math.max(0.01f, Math.min(0.99f, v)); }

    /** Svislá / vodorovná čára přes střed (v zobrazení). */
    void preset(boolean vertical) {
        float[] a = fromView(vertical ? 0.5f : 0.1f, vertical ? 0.1f : 0.5f), b = fromView(vertical ? 0.5f : 0.9f, vertical ? 0.9f : 0.5f);
        line[0] = a[0]; line[1] = a[1]; line[2] = b[0]; line[3] = b[1];
        invalidate();
        if (onChange != null) onChange.run();
    }
}
