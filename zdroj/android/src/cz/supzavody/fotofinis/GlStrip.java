package cz.supzavody.fotofinis;

import android.graphics.Bitmap;
import android.graphics.SurfaceTexture;
import android.opengl.EGL14;
import android.opengl.EGLConfig;
import android.opengl.EGLContext;
import android.opengl.EGLDisplay;
import android.opengl.EGLSurface;
import android.opengl.GLES11Ext;
import android.opengl.GLES20;
import android.os.Handler;
import android.os.HandlerThread;
import android.view.Surface;

import java.nio.ByteBuffer;
import java.nio.ByteOrder;
import java.nio.FloatBuffer;
import java.util.ArrayList;
import java.util.List;
import java.util.concurrent.CountDownLatch;
import java.util.concurrent.Semaphore;

/**
 * 0.4: snímky z kamery do vlastní textury (OpenGL ES 2) – z každého snímku se přečte středová čára obrazu (1 × N bodů) a uloží jako sloupec
 * pásu foto finiše. Zároveň počítá snímky a jejich časy (SurfaceTexture.getTimestamp = čas snímače).
 * V CaptureResult Xiaomi hlásí jen každý 4. snímek, snímky samotné ale chodí všechny – měří se proto tady.
 */
class GlStrip implements SurfaceTexture.OnFrameAvailableListener {
    final int w, h, n, max;
    HandlerThread th;
    Handler hd;
    EGLDisplay dpy;
    EGLContext ctx;
    EGLSurface pb;
    int oes, ftex, fbo, prog, aPos, uMat, uX;
    SurfaceTexture st;
    Surface surface;
    ByteBuffer buf;
    FloatBuffer quad;
    final float[] mat = new float[16];
    final List<byte[]> cols = new ArrayList<byte[]>();
    final List<Long> ts = new ArrayList<Long>();
    volatile int frames;
    volatile boolean stop;
    /** 0.5: uvolní se po každém zpracovaném snímku – dekodér posílá další snímek až potom (žádný se neztratí). */
    final Semaphore avail = new Semaphore(0);
    String err;

    GlStrip(int w, int h, int seconds) {
        this.w = w; this.h = h;
        n = Math.min(h, 1080);   // délka čáry (bodů) – svislá střední čára obrazu snímače
        max = 480 * seconds;
    }

    /** Spustí vlákno, připraví EGL a vrátí plochu pro kameru (čeká na vlákno). */
    Surface start() throws Exception {
        th = new HandlerThread("gl");
        th.start();
        hd = new Handler(th.getLooper());
        final CountDownLatch l = new CountDownLatch(1);
        hd.post(new Runnable() {
            public void run() {
                try { init(); } catch (Throwable e) { err = e.toString(); }
                l.countDown();
            }
        });
        l.await();
        if (err != null) throw new Exception("OpenGL: " + err);
        return surface;
    }

    static int shader(int type, String src) {
        int s = GLES20.glCreateShader(type);
        GLES20.glShaderSource(s, src);
        GLES20.glCompileShader(s);
        int[] ok = new int[1];
        GLES20.glGetShaderiv(s, GLES20.GL_COMPILE_STATUS, ok, 0);
        if (ok[0] == 0) throw new RuntimeException("shader: " + GLES20.glGetShaderInfoLog(s));
        return s;
    }

    void init() {
        dpy = EGL14.eglGetDisplay(EGL14.EGL_DEFAULT_DISPLAY);
        int[] v = new int[2];
        if (!EGL14.eglInitialize(dpy, v, 0, v, 1)) throw new RuntimeException("eglInitialize");
        int[] attr = {EGL14.EGL_RED_SIZE, 8, EGL14.EGL_GREEN_SIZE, 8, EGL14.EGL_BLUE_SIZE, 8, EGL14.EGL_ALPHA_SIZE, 8,
                EGL14.EGL_RENDERABLE_TYPE, EGL14.EGL_OPENGL_ES2_BIT, EGL14.EGL_SURFACE_TYPE, EGL14.EGL_PBUFFER_BIT, EGL14.EGL_NONE};
        EGLConfig[] cf = new EGLConfig[1];
        int[] num = new int[1];
        if (!EGL14.eglChooseConfig(dpy, attr, 0, cf, 0, 1, num, 0) || num[0] < 1) throw new RuntimeException("eglChooseConfig");
        ctx = EGL14.eglCreateContext(dpy, cf[0], EGL14.EGL_NO_CONTEXT, new int[]{EGL14.EGL_CONTEXT_CLIENT_VERSION, 2, EGL14.EGL_NONE}, 0);
        pb = EGL14.eglCreatePbufferSurface(dpy, cf[0], new int[]{EGL14.EGL_WIDTH, 1, EGL14.EGL_HEIGHT, 1, EGL14.EGL_NONE}, 0);
        if (!EGL14.eglMakeCurrent(dpy, pb, pb, ctx)) throw new RuntimeException("eglMakeCurrent");

        int[] t = new int[2];
        GLES20.glGenTextures(2, t, 0);
        oes = t[0]; ftex = t[1];
        GLES20.glBindTexture(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, oes);
        GLES20.glTexParameteri(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, GLES20.GL_TEXTURE_MIN_FILTER, GLES20.GL_LINEAR);
        GLES20.glTexParameteri(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, GLES20.GL_TEXTURE_MAG_FILTER, GLES20.GL_LINEAR);
        GLES20.glTexParameteri(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, GLES20.GL_TEXTURE_WRAP_S, GLES20.GL_CLAMP_TO_EDGE);
        GLES20.glTexParameteri(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, GLES20.GL_TEXTURE_WRAP_T, GLES20.GL_CLAMP_TO_EDGE);
        GLES20.glBindTexture(GLES20.GL_TEXTURE_2D, ftex);
        GLES20.glTexImage2D(GLES20.GL_TEXTURE_2D, 0, GLES20.GL_RGBA, 1, n, 0, GLES20.GL_RGBA, GLES20.GL_UNSIGNED_BYTE, null);
        GLES20.glTexParameteri(GLES20.GL_TEXTURE_2D, GLES20.GL_TEXTURE_MIN_FILTER, GLES20.GL_NEAREST);
        GLES20.glTexParameteri(GLES20.GL_TEXTURE_2D, GLES20.GL_TEXTURE_MAG_FILTER, GLES20.GL_NEAREST);
        int[] f = new int[1];
        GLES20.glGenFramebuffers(1, f, 0);
        fbo = f[0];
        GLES20.glBindFramebuffer(GLES20.GL_FRAMEBUFFER, fbo);
        GLES20.glFramebufferTexture2D(GLES20.GL_FRAMEBUFFER, GLES20.GL_COLOR_ATTACHMENT0, GLES20.GL_TEXTURE_2D, ftex, 0);
        if (GLES20.glCheckFramebufferStatus(GLES20.GL_FRAMEBUFFER) != GLES20.GL_FRAMEBUFFER_COMPLETE) throw new RuntimeException("framebuffer");

        String vs = "attribute vec2 aPos; uniform mat4 uMat; uniform float uX; varying vec2 vUv;\n"
                + "void main() { gl_Position = vec4(aPos, 0.0, 1.0); vUv = (uMat * vec4(uX, (aPos.y + 1.0) * 0.5, 0.0, 1.0)).xy; }";
        String fs = "#extension GL_OES_EGL_image_external : require\nprecision mediump float; varying vec2 vUv; uniform samplerExternalOES uTex;\n"
                + "void main() { gl_FragColor = texture2D(uTex, vUv); }";
        prog = GLES20.glCreateProgram();
        GLES20.glAttachShader(prog, shader(GLES20.GL_VERTEX_SHADER, vs));
        GLES20.glAttachShader(prog, shader(GLES20.GL_FRAGMENT_SHADER, fs));
        GLES20.glLinkProgram(prog);
        aPos = GLES20.glGetAttribLocation(prog, "aPos");
        uMat = GLES20.glGetUniformLocation(prog, "uMat");
        uX = GLES20.glGetUniformLocation(prog, "uX");
        quad = ByteBuffer.allocateDirect(8 * 4).order(ByteOrder.nativeOrder()).asFloatBuffer();
        quad.put(new float[]{-1, -1, 1, -1, -1, 1, 1, 1}).position(0);
        buf = ByteBuffer.allocateDirect(n * 4).order(ByteOrder.nativeOrder());

        st = new SurfaceTexture(oes);
        st.setDefaultBufferSize(w, h);
        st.setOnFrameAvailableListener(this, hd);
        surface = new Surface(st);
    }

    @Override
    public void onFrameAvailable(SurfaceTexture s) {
        try {
            st.updateTexImage();
            if (stop) return;
            long t = st.getTimestamp();
            st.getTransformMatrix(mat);
            GLES20.glBindFramebuffer(GLES20.GL_FRAMEBUFFER, fbo);
            GLES20.glViewport(0, 0, 1, n);
            GLES20.glUseProgram(prog);
            GLES20.glActiveTexture(GLES20.GL_TEXTURE0);
            GLES20.glBindTexture(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, oes);
            GLES20.glUniformMatrix4fv(uMat, 1, false, mat, 0);
            GLES20.glUniform1f(uX, 0.5f);
            GLES20.glEnableVertexAttribArray(aPos);
            GLES20.glVertexAttribPointer(aPos, 2, GLES20.GL_FLOAT, false, 0, quad);
            GLES20.glDrawArrays(GLES20.GL_TRIANGLE_STRIP, 0, 4);
            buf.position(0);
            GLES20.glReadPixels(0, 0, 1, n, GLES20.GL_RGBA, GLES20.GL_UNSIGNED_BYTE, buf);
            frames++;
            synchronized (this) {
                ts.add(t);
                if (cols.size() < max) { byte[] c = new byte[n * 4]; buf.position(0); buf.get(c); cols.add(c); }
            }
        } catch (Throwable e) {
            if (err == null) err = e.toString();
        } finally {
            avail.release();
        }
    }

    synchronized long[] times() {
        long[] a = new long[ts.size()];
        for (int i = 0; i < a.length; i++) a[i] = ts.get(i);
        return a;
    }

    /** Pás foto finiše: sloupec = snímek, nahoře konec čáry s vyšší souřadnicí y textury. */
    synchronized Bitmap bitmap() { return toBitmap(cols, n); }

    /** Sloupce RGBA (index 0 = dole) → obrázek. */
    static Bitmap toBitmap(List<byte[]> cols, int n) {
        int W = cols.size();
        if (W < 2) return null;
        int[] px = new int[W * n];
        for (int x = 0; x < W; x++) {
            byte[] c = cols.get(x);
            for (int i = 0; i < n; i++) {
                int o = i * 4, y = n - 1 - i;
                px[y * W + x] = 0xff000000 | ((c[o] & 0xff) << 16) | ((c[o + 1] & 0xff) << 8) | (c[o + 2] & 0xff);
            }
        }
        return Bitmap.createBitmap(px, W, n, Bitmap.Config.ARGB_8888);
    }

    void release() {
        stop = true;
        if (hd == null) return;
        hd.post(new Runnable() {
            public void run() {
                try { if (st != null) st.release(); } catch (Throwable ignored) { }
                try { if (surface != null) surface.release(); } catch (Throwable ignored) { }
                try {
                    EGL14.eglMakeCurrent(dpy, EGL14.EGL_NO_SURFACE, EGL14.EGL_NO_SURFACE, EGL14.EGL_NO_CONTEXT);
                    EGL14.eglDestroySurface(dpy, pb);
                    EGL14.eglDestroyContext(dpy, ctx);
                    EGL14.eglTerminate(dpy);
                } catch (Throwable ignored) { }
                th.quitSafely();
            }
        });
    }
}
