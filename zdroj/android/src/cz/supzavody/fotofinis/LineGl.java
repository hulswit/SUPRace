package cz.supzavody.fotofinis;

import android.graphics.Bitmap;
import android.opengl.GLES20;

import java.nio.ByteBuffer;
import java.nio.ByteOrder;
import java.util.ArrayList;
import java.util.List;
import java.util.concurrent.Semaphore;

/**
 * 0.6: pás foto finiše z dekódovaného videa – z každého snímku se přečte cílová čára A → B (souřadnice obrazu 0–1, y dolů) jako sloupec
 * n bodů (nahoře A). Dekodér posílá další snímek až po zpracování předchozího (semafor), takže se žádný neztratí.
 */
class LineGl extends GlBase {
    final float ax, ay, bx, by;
    /** Matice náhledu (kamera → obraz) – snímky z dekodéru nemají otočení snímače, to nese jen náhled. */
    final float[] live;
    final int n, max;
    int prog, fbo;
    ByteBuffer buf;
    final List<byte[]> cols = new ArrayList<byte[]>();
    final List<Long> ts = new ArrayList<Long>();
    final Semaphore avail = new Semaphore(0);

    LineGl(int w, int h, float ax, float ay, float bx, float by, int n, int max, float[] live) {
        super(w, h);
        this.live = live;
        this.ax = ax; this.ay = ay; this.bx = bx; this.by = by; this.n = n; this.max = max;
    }

    @Override
    void init() {
        // y obrazu dolů → v textury nahoru; řádek FBO odspodu: s = 0 dole = bod B, s = 1 nahoře = bod A
        // bod obrazu p → souřadnice bufferu kamery (matice náhledu bez převrácení osy y, které přidává SurfaceTexture) → textura dekodéru
        prog = program("attribute vec2 aPos; uniform mat4 uMat; uniform mat4 uLive; uniform vec2 uA; uniform vec2 uB; varying vec2 vUv;\n"
                + "void main() { gl_Position = vec4(aPos, 0.0, 1.0); float s = (aPos.y + 1.0) * 0.5; vec2 p = mix(uB, uA, s);"
                + " vec4 q = uLive * vec4(p, 0.0, 1.0); q.y = 1.0 - q.y; vUv = (uMat * vec4(q.xy, 0.0, 1.0)).xy; }", FS);
        fbo = fbo(1, n)[0];
        buf = ByteBuffer.allocateDirect(n * 4).order(ByteOrder.nativeOrder());
    }

    @Override
    void frame(long t) {
        GLES20.glBindFramebuffer(GLES20.GL_FRAMEBUFFER, fbo);
        GLES20.glViewport(0, 0, 1, n);
        GLES20.glUseProgram(prog);
        GLES20.glUniform2f(GLES20.glGetUniformLocation(prog, "uA"), ax, 1 - ay);
        GLES20.glUniform2f(GLES20.glGetUniformLocation(prog, "uB"), bx, 1 - by);
        GLES20.glUniformMatrix4fv(GLES20.glGetUniformLocation(prog, "uLive"), 1, false, live, 0);
        draw(prog);
        buf.position(0);
        GLES20.glReadPixels(0, 0, 1, n, GLES20.GL_RGBA, GLES20.GL_UNSIGNED_BYTE, buf);
        synchronized (this) {
            ts.add(t);
            if (cols.size() < max) { byte[] c = new byte[n * 4]; buf.position(0); buf.get(c); cols.add(c); }
        }
    }

    @Override
    void after() { avail.release(); }

    synchronized Bitmap bitmap() { return GlStrip.toBitmap(cols, n); }

    synchronized long[] times() {
        long[] a = new long[ts.size()];
        for (int i = 0; i < a.length; i++) a[i] = ts.get(i);
        return a;
    }
}
