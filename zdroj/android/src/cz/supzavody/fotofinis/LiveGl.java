package cz.supzavody.fotofinis;

import android.graphics.Bitmap;
import android.opengl.GLES20;
import android.os.SystemClock;

import java.nio.ByteBuffer;
import java.nio.ByteOrder;

/**
 * 0.6: náhled kamery pro zamíření a zakreslení cílové čáry – snímky z kamery (náhled jde jen ~60 snímků/s) a každých 150 ms obrázek
 * (delší strana 640 bodů) v souřadnicích obrazu (u, v), ve kterých se pak skládá pás.
 */
class LiveGl extends GlBase {
    interface Cb { void snap(Bitmap b); }

    final Cb cb;
    int prog, fbo, sw, sh;
    ByteBuffer buf;
    long last;
    volatile boolean sw90;
    /** Poslední matice náhledu (pro skládání pásu z dekódovaného videa). */
    final float[] live = new float[16];
    volatile boolean hasLive;

    LiveGl(int w, int h, Cb cb) { super(w, h); this.cb = cb; }

    @Override
    void init() {
        prog = program("attribute vec2 aPos; uniform mat4 uMat; varying vec2 vUv;\n"
                + "void main() { gl_Position = vec4(aPos, 0.0, 1.0); vUv = (uMat * vec4((aPos + 1.0) * 0.5, 0.0, 1.0)).xy; }", FS);
    }

    @Override
    void frame(long t) {
        long now = SystemClock.elapsedRealtime();
        if (now - last < 150) return;
        last = now;
        synchronized (live) { System.arraycopy(mat, 0, live, 0, 16); hasLive = true; }
        if (fbo == 0) {   // rozměry obrazu podle matice (otočení snímače)
            sw90 = swapped();
            int iw = sw90 ? h : w, ih = sw90 ? w : h;
            float k = 640f / Math.max(iw, ih);
            sw = Math.round(iw * k); sh = Math.round(ih * k);
            fbo = fbo(sw, sh)[0];
            buf = ByteBuffer.allocateDirect(sw * sh * 4).order(ByteOrder.nativeOrder());
        }
        GLES20.glBindFramebuffer(GLES20.GL_FRAMEBUFFER, fbo);
        GLES20.glViewport(0, 0, sw, sh);
        draw(prog);
        buf.position(0);
        GLES20.glReadPixels(0, 0, sw, sh, GLES20.GL_RGBA, GLES20.GL_UNSIGNED_BYTE, buf);
        cb.snap(toBitmap(buf, sw, sh));
    }

    float[] liveMatrix() { synchronized (live) { return live.clone(); } }

    /** Rozměry obrazu v plném rozlišení (body) – pro délku čáry. */
    int imgW() { return sw90 ? h : w; }
    int imgH() { return sw90 ? w : h; }
}
