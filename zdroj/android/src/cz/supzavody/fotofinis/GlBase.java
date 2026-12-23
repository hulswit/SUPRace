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
import java.util.concurrent.CountDownLatch;

/**
 * 0.6: společný základ pro OpenGL ES 2 nad snímky z kamery nebo dekodéru: vlastní vlákno, EGL (pbuffer 1 × 1), externí textura,
 * SurfaceTexture a vykreslení do FBO. Souřadnice obrazu (u, v) 0–1 se přes transformační matici SurfaceTexture převádějí na texturu –
 * náhled i pás foto finiše tak používají stejný „obraz“ (čára zakreslená v náhledu sedí s pásem bez ohledu na otočení snímače).
 */
abstract class GlBase implements SurfaceTexture.OnFrameAvailableListener {
    final int w, h;
    HandlerThread th;
    Handler hd;
    EGLDisplay dpy;
    EGLContext ctx;
    EGLSurface pb;
    int oes;
    SurfaceTexture st;
    Surface surface;
    FloatBuffer quad;
    final float[] mat = new float[16];
    volatile int frames;
    volatile boolean stop;
    volatile String err;

    GlBase(int w, int h) { this.w = w; this.h = h; }

    Surface start(String name) throws Exception {
        th = new HandlerThread(name);
        th.start();
        hd = new Handler(th.getLooper());
        final CountDownLatch l = new CountDownLatch(1);
        hd.post(new Runnable() {
            public void run() {
                try { initEgl(); init(); } catch (Throwable e) { err = e.toString(); }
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

    static int program(String vs, String fs) {
        int p = GLES20.glCreateProgram();
        GLES20.glAttachShader(p, shader(GLES20.GL_VERTEX_SHADER, vs));
        GLES20.glAttachShader(p, shader(GLES20.GL_FRAGMENT_SHADER, fs));
        GLES20.glLinkProgram(p);
        int[] ok = new int[1];
        GLES20.glGetProgramiv(p, GLES20.GL_LINK_STATUS, ok, 0);
        if (ok[0] == 0) throw new RuntimeException("program: " + GLES20.glGetProgramInfoLog(p));
        return p;
    }

    static final String FS = "#extension GL_OES_EGL_image_external : require\nprecision mediump float; varying vec2 vUv; uniform samplerExternalOES uTex;\n"
            + "void main() { gl_FragColor = texture2D(uTex, vUv); }";

    /** FBO s texturou RGBA velikosti fw × fh; vrací {fbo, textura}. */
    static int[] fbo(int fw, int fh) {
        int[] t = new int[1];
        GLES20.glGenTextures(1, t, 0);
        GLES20.glBindTexture(GLES20.GL_TEXTURE_2D, t[0]);
        GLES20.glTexImage2D(GLES20.GL_TEXTURE_2D, 0, GLES20.GL_RGBA, fw, fh, 0, GLES20.GL_RGBA, GLES20.GL_UNSIGNED_BYTE, null);
        GLES20.glTexParameteri(GLES20.GL_TEXTURE_2D, GLES20.GL_TEXTURE_MIN_FILTER, GLES20.GL_NEAREST);
        GLES20.glTexParameteri(GLES20.GL_TEXTURE_2D, GLES20.GL_TEXTURE_MAG_FILTER, GLES20.GL_NEAREST);
        int[] f = new int[1];
        GLES20.glGenFramebuffers(1, f, 0);
        GLES20.glBindFramebuffer(GLES20.GL_FRAMEBUFFER, f[0]);
        GLES20.glFramebufferTexture2D(GLES20.GL_FRAMEBUFFER, GLES20.GL_COLOR_ATTACHMENT0, GLES20.GL_TEXTURE_2D, t[0], 0);
        if (GLES20.glCheckFramebufferStatus(GLES20.GL_FRAMEBUFFER) != GLES20.GL_FRAMEBUFFER_COMPLETE) throw new RuntimeException("framebuffer");
        return new int[]{f[0], t[0]};
    }

    void initEgl() {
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
        int[] t = new int[1];
        GLES20.glGenTextures(1, t, 0);
        oes = t[0];
        GLES20.glBindTexture(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, oes);
        GLES20.glTexParameteri(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, GLES20.GL_TEXTURE_MIN_FILTER, GLES20.GL_LINEAR);
        GLES20.glTexParameteri(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, GLES20.GL_TEXTURE_MAG_FILTER, GLES20.GL_LINEAR);
        GLES20.glTexParameteri(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, GLES20.GL_TEXTURE_WRAP_S, GLES20.GL_CLAMP_TO_EDGE);
        GLES20.glTexParameteri(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, GLES20.GL_TEXTURE_WRAP_T, GLES20.GL_CLAMP_TO_EDGE);
        quad = ByteBuffer.allocateDirect(8 * 4).order(ByteOrder.nativeOrder()).asFloatBuffer();
        quad.put(new float[]{-1, -1, 1, -1, -1, 1, 1, 1}).position(0);
        st = new SurfaceTexture(oes);
        st.setDefaultBufferSize(w, h);
        st.setOnFrameAvailableListener(this, hd);
        surface = new Surface(st);
    }

    /** Programy a FBO potomka (na vlákně GL). */
    abstract void init();

    /** Snímek je v textuře (po updateTexImage); t = čas snímku (ns). */
    abstract void frame(long t);

    @Override
    public void onFrameAvailable(SurfaceTexture s) {
        try {
            st.updateTexImage();
            if (stop) return;
            st.getTransformMatrix(mat);
            frames++;
            frame(st.getTimestamp());
        } catch (Throwable e) {
            if (err == null) err = e.toString();
        } finally {
            after();
        }
    }

    void after() { }

    /** Kreslí obdélník přes celý viewport s programem p (atribut aPos, uniform uMat, textura 0). */
    void draw(int p) {
        GLES20.glUseProgram(p);
        GLES20.glActiveTexture(GLES20.GL_TEXTURE0);
        GLES20.glBindTexture(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, oes);
        GLES20.glUniformMatrix4fv(GLES20.glGetUniformLocation(p, "uMat"), 1, false, mat, 0);
        int a = GLES20.glGetAttribLocation(p, "aPos");
        GLES20.glEnableVertexAttribArray(a);
        GLES20.glVertexAttribPointer(a, 2, GLES20.GL_FLOAT, false, 0, quad);
        GLES20.glDrawArrays(GLES20.GL_TRIANGLE_STRIP, 0, 4);
    }

    /** Matice prohazuje osy (snímač otočený o 90°) → obraz má rozměry h × w. */
    boolean swapped() { return Math.abs(mat[0]) < 0.5f; }

    /** RGBA řádky odspodu (glReadPixels) → Bitmap shora. */
    static Bitmap toBitmap(ByteBuffer b, int bw, int bh) {
        int[] px = new int[bw * bh];
        b.position(0);
        for (int y = 0; y < bh; y++) {
            int row = (bh - 1 - y) * bw;
            for (int x = 0; x < bw; x++) {
                int r = b.get() & 0xff, g = b.get() & 0xff, bl = b.get() & 0xff;
                b.get();
                px[row + x] = 0xff000000 | (r << 16) | (g << 8) | bl;
            }
        }
        return Bitmap.createBitmap(px, bw, bh, Bitmap.Config.ARGB_8888);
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
