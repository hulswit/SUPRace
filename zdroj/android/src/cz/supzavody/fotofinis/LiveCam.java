package cz.supzavody.fotofinis;

import android.content.Context;
import android.graphics.Bitmap;
import android.graphics.Rect;
import android.graphics.SurfaceTexture;
import android.hardware.camera2.CameraCaptureSession;
import android.hardware.camera2.CameraCharacteristics;
import android.hardware.camera2.CameraConstrainedHighSpeedCaptureSession;
import android.hardware.camera2.CameraDevice;
import android.hardware.camera2.CameraManager;
import android.hardware.camera2.CaptureRequest;
import android.media.MediaCodec;
import android.media.MediaCodecInfo;
import android.media.MediaFormat;
import android.media.MediaMuxer;
import android.os.Bundle;
import android.os.Handler;
import android.os.HandlerThread;
import android.os.SystemClock;
import android.util.Range;
import android.view.Surface;

import java.nio.ByteBuffer;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.Collections;
import java.util.List;

/**
 * Kamera pro foto finiš (0.6+). Zpomalené snímání (Camera2 high speed) do kodéru H.264 – jen se záznamovým výstupem telefon snímá plnou
 * rychlostí. Po ⏺ se zakódované snímky zapisují do MP4 (MediaMuxer) od klíčového snímku, po ⏹ se soubor uzavře.
 * Způsoby náhledu (mode):
 *   0 = OpenGL (LiveGl) jako druhý výstup zpomaleného snímání – Xiaomi;
 *   1 = TextureView jako druhý výstup (0.8);
 *   2 = 0.10: náhled jen před natáčením – běžné snímání do TextureView, při ⏺ se přepne na zpomalené snímání jen do kodéru (bez náhledu)
 *       a po ⏹ zpět; pro telefony, kterým se zpomalené snímání s náhledem zasekne (LG G8).
 * Časy snímků (ns) = časy snímače; převod na čas serveru: realtime → SystemClock.elapsedRealtimeNanos, jinak System.nanoTime.
 */
class LiveCam {
    interface Cb {
        void snap(Bitmap b);
        void state(String s);
        void failed(String msg);
    }

    static final String[] MODES = {"OpenGL", "systémový", "jen před natáčením"};

    final Context ctx;
    final MainActivity.Opt o;
    final Cb cb;
    final int mode;
    HandlerThread ht, ct;
    Handler h, hc;
    CameraDevice cd;
    CameraCaptureSession sess, prev;
    MediaCodec mc;
    Surface es;
    LiveGl gl;
    volatile MediaFormat outFmt;
    volatile boolean realtime, closed, hsOn;
    // záznam
    MediaMuxer mux;
    int track = -1;
    volatile boolean rec, waitKey;
    final List<Long> pts = Collections.synchronizedList(new ArrayList<Long>());   // časy zapsaných snímků (µs)
    String file;
    long recStartEr, recStartNt, recStartWall;
    volatile long bytes;

    final SurfaceTexture tvTex;
    Surface tvSurf;
    volatile int tvFrames;
    volatile boolean tvHas;
    final float[] tvMat = new float[16];

    // zoom (výřez snímače SCALER_CROP_REGION – povolený i v zpomaleném snímání)
    Rect active;
    volatile float maxZoom = 1, zoom = 1;
    CaptureRequest.Builder bld, pbld;

    LiveCam(Context ctx, MainActivity.Opt o, int mode, SurfaceTexture tvTex, Cb cb) {
        this.ctx = ctx; this.o = o; this.mode = mode; this.tvTex = tvTex; this.cb = cb;
    }

    /** TextureView ukázal nový snímek (vlákno UI). */
    void tvUpdated() {
        if (tvTex == null) return;
        synchronized (tvMat) { tvTex.getTransformMatrix(tvMat); tvHas = true; }
        tvFrames++;
    }

    boolean hasLive() { return tvTex != null ? tvHas : gl != null && gl.hasLive; }

    float[] liveMatrix() {
        if (tvTex != null) synchronized (tvMat) { return tvMat.clone(); }
        return gl.liveMatrix();
    }

    /** Rozměry obrazu v plném rozlišení (snímač otočený o 90° → prohozené). */
    int imgW() { return Math.abs(liveMatrix()[0]) < 0.5f ? o.size.getHeight() : o.size.getWidth(); }
    int imgH() { return Math.abs(liveMatrix()[0]) < 0.5f ? o.size.getWidth() : o.size.getHeight(); }

    int previewFrames() { return tvTex != null ? tvFrames : gl != null ? gl.frames : 0; }

    Rect crop(float z) {
        int cw = Math.round(active.width() / z), ch = Math.round(active.height() / z);
        int x = active.left + (active.width() - cw) / 2, y = active.top + (active.height() - ch) / 2;
        return new Rect(x, y, x + cw, y + ch);
    }

    /** Nastaví zoom (1 … maxZoom) – nový opakovaný požadavek běžícího snímání. */
    void setZoom(final float z) {
        zoom = Math.max(1, Math.min(maxZoom, z));
        if (h == null) return;
        h.post(new Runnable() {
            public void run() {
                try {
                    if (closed || active == null) return;
                    if (hsOn && bld != null && sess != null) {
                        bld.set(CaptureRequest.SCALER_CROP_REGION, crop(zoom));
                        sess.setRepeatingBurst(((CameraConstrainedHighSpeedCaptureSession) sess).createHighSpeedRequestList(bld.build()), null, h);
                    } else if (pbld != null && prev != null) {
                        pbld.set(CaptureRequest.SCALER_CROP_REGION, crop(zoom));
                        prev.setRepeatingRequest(pbld.build(), null, h);
                    }
                } catch (Throwable ignored) { }
            }
        });
    }

    static MediaCodec encoder(MainActivity.Opt o, MediaCodec.Callback cbk, Handler h) throws Exception {
        MediaCodec mc = MediaCodec.createEncoderByType("video/avc");
        mc.setCallback(cbk, h);
        int w = o.size.getWidth(), hh = o.size.getHeight();
        int[][] tries = {{o.fps, o.fps, 1}, {o.fps, o.fps, 0}, {o.fps, 0, 0}, {30, o.fps, 0}};   // {snímky/s, provozní rychlost, baseline}
        Exception last = null;
        for (int[] t : tries) {
            try {
                MediaFormat f = MediaFormat.createVideoFormat("video/avc", w, hh);
                f.setInteger(MediaFormat.KEY_COLOR_FORMAT, MediaCodecInfo.CodecCapabilities.COLOR_FormatSurface);
                f.setInteger(MediaFormat.KEY_BIT_RATE, (int) Math.min(50_000_000L, (long) w * hh * o.fps / 9));
                f.setInteger(MediaFormat.KEY_FRAME_RATE, t[0]);
                f.setInteger(MediaFormat.KEY_I_FRAME_INTERVAL, 1);
                f.setInteger("max-bframes", 0);   // pořadí snímků = pořadí v souboru
                f.setInteger("priority", 0);   // kodér v reálném čase
                if (t[1] > 0) f.setInteger(MediaFormat.KEY_OPERATING_RATE, t[1]);
                if (t[2] == 1) f.setInteger(MediaFormat.KEY_PROFILE, MediaCodecInfo.CodecProfileLevel.AVCProfileBaseline);
                mc.configure(f, null, null, MediaCodec.CONFIGURE_FLAG_ENCODE);
                return mc;
            } catch (Exception e) { last = e; try { mc.reset(); } catch (Throwable ignored) { } }
        }
        mc.release();
        throw new Exception("kodér H.264 " + w + "×" + hh + " nejde nastavit: " + last);
    }

    void open() {
        ht = new HandlerThread("kamera"); ht.start(); h = new Handler(ht.getLooper());
        ct = new HandlerThread("koder"); ct.start(); hc = new Handler(ct.getLooper());
        final CameraManager cm = (CameraManager) ctx.getSystemService(Context.CAMERA_SERVICE);
        try {
            CameraCharacteristics cc = cm.getCameraCharacteristics(o.id);
            Integer ts = cc.get(CameraCharacteristics.SENSOR_INFO_TIMESTAMP_SOURCE);
            realtime = ts != null && ts == 1;
            active = cc.get(CameraCharacteristics.SENSOR_INFO_ACTIVE_ARRAY_SIZE);
            Float mz = cc.get(CameraCharacteristics.SCALER_AVAILABLE_MAX_DIGITAL_ZOOM);
            maxZoom = active == null || mz == null ? 1 : Math.max(1, Math.min(8, mz));
            zoom = Math.max(1, Math.min(maxZoom, zoom));
            cb.state("otevírám kameru…");
            cm.openCamera(o.id, new CameraDevice.StateCallback() {
                @Override
                public void onOpened(CameraDevice d) {
                    cd = d;
                    if (closed) { d.close(); return; }
                    try { configure(); } catch (Throwable e) { fail("Kameru nejde spustit: " + e.getMessage()); }
                }

                @Override
                public void onDisconnected(CameraDevice d) { cd = d; fail("Kamera se odpojila (používá ji jiná aplikace?)."); }

                @Override
                public void onError(CameraDevice d, int e) { cd = d; fail("Chyba kamery " + e + " – nepoužívá ji jiná aplikace?"); }
            }, h);
        } catch (Throwable e) {
            fail("Kameru nejde otevřít: " + e.getMessage());
        }
    }

    void configure() throws Exception {
        mc = encoder(o, new MediaCodec.Callback() {
            public void onInputBufferAvailable(MediaCodec c, int i) { }
            public void onOutputBufferAvailable(MediaCodec c, int i, MediaCodec.BufferInfo bi) { output(c, i, bi); }
            public void onError(MediaCodec c, MediaCodec.CodecException e) { fail("Chyba kodéru videa: " + e.getMessage()); }
            public void onOutputFormatChanged(MediaCodec c, MediaFormat f) { outFmt = f; }
        }, hc);
        es = mc.createInputSurface();
        mc.start();
        if (tvTex != null) {
            tvTex.setDefaultBufferSize(o.size.getWidth(), o.size.getHeight());
            tvSurf = new Surface(tvTex);
        }
        if (mode == 2) { preview(); return; }
        Surface s = tvSurf;
        if (s == null) {
            gl = new LiveGl(o.size.getWidth(), o.size.getHeight(), new LiveGl.Cb() { public void snap(Bitmap b) { cb.snap(b); } });
            s = gl.start("nahled");
        }
        highSpeed(s);
    }

    /** Běžné snímání jen do náhledu (způsob 2, před a po natáčení). */
    void preview() throws Exception {
        hsOn = false;
        cd.createCaptureSession(Arrays.asList(tvSurf), new CameraCaptureSession.StateCallback() {
            @Override
            public void onConfigured(CameraCaptureSession cs) {
                if (closed) return;
                prev = cs;
                try {
                    CaptureRequest.Builder b = cd.createCaptureRequest(CameraDevice.TEMPLATE_PREVIEW);
                    b.addTarget(tvSurf);
                    if (active != null && zoom > 1.001f) b.set(CaptureRequest.SCALER_CROP_REGION, crop(zoom));
                    pbld = b;
                    cs.setRepeatingRequest(b.build(), null, h);
                    cb.state("kamera běží");
                } catch (Throwable e) { fail("Náhled nejde spustit: " + e.getMessage()); }
            }

            @Override
            public void onConfigureFailed(CameraCaptureSession cs) { fail("Náhled kamery nejde spustit."); }
        }, h);
    }

    /** Zpomalené snímání: náhled (nebo nic) + kodér. */
    void highSpeed(final Surface s) throws Exception {
        List<Surface> outs = s != null ? Arrays.asList(s, es) : Arrays.asList(es);
        sessParams = HsSession.create(cd, outs, o.lo, o.fps, new CameraCaptureSession.StateCallback() {
            @Override
            public void onConfigured(CameraCaptureSession cs) {
                if (closed) return;
                sess = cs;
                try {
                    CaptureRequest.Builder b = cd.createCaptureRequest(CameraDevice.TEMPLATE_RECORD);
                    if (s != null) b.addTarget(s);
                    b.addTarget(es);
                    b.set(CaptureRequest.CONTROL_AE_TARGET_FPS_RANGE, new Range<Integer>(o.lo, o.fps));
                    if (active != null && zoom > 1.001f) b.set(CaptureRequest.SCALER_CROP_REGION, crop(zoom));
                    bld = b;
                    cs.setRepeatingBurst(((CameraConstrainedHighSpeedCaptureSession) cs).createHighSpeedRequestList(b.build()), null, h);
                    hsOn = true;
                    if (mode == 2) syncFrame(); else cb.state("kamera běží");
                } catch (Throwable e) { fail("Snímání nejde spustit: " + e.getMessage()); }
            }

            @Override
            public void onConfigureFailed(CameraCaptureSession cs) { fail("Telefon zpomalené snímání odmítl spustit."); }
        }, h);
    }

    volatile boolean sessParams;

    void syncFrame() {
        try { Bundle p = new Bundle(); p.putInt(MediaCodec.PARAMETER_KEY_REQUEST_SYNC_FRAME, 0); mc.setParameters(p); } catch (Throwable ignored) { }
    }

    // 0.19: předzáznam – zakódované snímky posledních preUs µs v paměti (od klíčového snímku); ⏺ s fromWall je zapíše na začátek videa
    volatile long preUs;
    final java.util.ArrayDeque<Object[]> ring = new java.util.ArrayDeque<Object[]>();   // {data, pts µs, flags}
    final java.util.ArrayDeque<Long> ringKeys = new java.util.ArrayDeque<Long>();
    long ringBytes;
    static final long RING_MAX = 200L << 20;

    /** Zapnout (sec > 0) / vypnout předzáznam. Způsob náhledu 2 kodér před ⏺ nekrmí – tam předzáznam nejde. */
    void setPre(final double sec) {
        if (hc == null) return;
        hc.post(new Runnable() { public void run() { preUs = (long) (sec * 1e6); if (preUs <= 0) ringClear(); } });
    }

    boolean canPre() { return mode != 2; }

    void ringClear() { ring.clear(); ringKeys.clear(); ringBytes = 0; }

    void ringAdd(MediaCodec c, int i, MediaCodec.BufferInfo bi) {
        boolean key = (bi.flags & MediaCodec.BUFFER_FLAG_KEY_FRAME) != 0;
        if (ring.isEmpty() && !key) return;   // fronta vždy začíná klíčovým snímkem
        ByteBuffer b = c.getOutputBuffer(i);
        byte[] d = new byte[bi.size];
        b.position(bi.offset); b.get(d);
        ring.addLast(new Object[]{d, bi.presentationTimeUs, key ? MediaCodec.BUFFER_FLAG_KEY_FRAME : 0});
        if (key) ringKeys.addLast(bi.presentationTimeUs);
        ringBytes += d.length;
        // ponechat od posledního klíčového snímku, který je starší než preUs (nebo přes limit paměti)
        while (ringKeys.size() >= 2) {
            java.util.Iterator<Long> it = ringKeys.iterator(); it.next();
            long second = it.next();
            if (second > bi.presentationTimeUs - preUs && ringBytes <= RING_MAX) break;
            ringKeys.pollFirst();
            while (!ring.isEmpty() && (Long) ring.peekFirst()[1] < second) ringBytes -= ((byte[]) ring.pollFirst()[0]).length;
        }
    }

    /** Výstup kodéru (vlákno kodéru): při záznamu zápis do MP4 od klíčového snímku (způsob 2: soubor se založí až s prvním snímkem). */
    void output(MediaCodec c, int i, MediaCodec.BufferInfo bi) {
        try {
            if (rec && bi.size > 0 && (bi.flags & MediaCodec.BUFFER_FLAG_CODEC_CONFIG) == 0) {
                if (mux == null && outFmt != null && file != null) {
                    mux = new MediaMuxer(file, MediaMuxer.OutputFormat.MUXER_OUTPUT_MPEG_4);
                    if (hint != 0) mux.setOrientationHint(hint);   // 0.15: otočení videa pro přehrávání (snímač + poloha telefonu)
                    track = mux.addTrack(outFmt);
                    mux.start();
                }
                boolean key = (bi.flags & MediaCodec.BUFFER_FLAG_KEY_FRAME) != 0;
                if (waitKey && key) waitKey = false;
                if (!waitKey && mux != null) {
                    ByteBuffer b = c.getOutputBuffer(i);
                    b.position(bi.offset);
                    b.limit(bi.offset + bi.size);
                    mux.writeSampleData(track, b, bi);
                    pts.add(bi.presentationTimeUs);
                    bytes += bi.size;
                }
            } else if (!rec && preUs > 0 && bi.size > 0 && (bi.flags & MediaCodec.BUFFER_FLAG_CODEC_CONFIG) == 0) ringAdd(c, i, bi);
        } catch (Throwable e) {
            rec = false;
            cb.failed("Zápis videa selhal: " + e.getMessage());
        }
        try { c.releaseOutputBuffer(i, false); } catch (Throwable ignored) { }
    }

    boolean ready() {
        if (closed) return false;
        return mode == 2 ? prev != null : sess != null && outFmt != null;
    }

    /** ⏺ – nový soubor MP4 v soukromé složce aplikace (způsob 2: přepnutí na zpomalené snímání bez náhledu). */
    int hint;

    void startRec(final String path, final int rot) throws Exception { startRec(path, rot, 0); }

    /** fromWall > 0 (hodiny telefonu, ms): video začne předzáznamem od posledního klíčového snímku před tímto časem. */
    void startRec(final String path, final int rot, final long fromWall) throws Exception {
        hint = ((rot % 360) + 360) % 360 / 90 * 90;
        if (!ready()) throw new Exception("Kamera ještě není připravená.");
        final Exception[] err = new Exception[1];
        final java.util.concurrent.CountDownLatch l = new java.util.concurrent.CountDownLatch(1);
        hc.post(new Runnable() {
            public void run() {
                try {
                    pts.clear(); bytes = 0; file = path; mux = null; track = -1;
                    recStartEr = SystemClock.elapsedRealtimeNanos(); recStartNt = System.nanoTime(); recStartWall = System.currentTimeMillis();
                    waitKey = true;
                    if (fromWall > 0 && !ring.isEmpty() && outFmt != null) {
                        long base = realtime ? recStartEr : recStartNt, from = ringKeys.peekFirst();
                        for (long k : ringKeys) if (recStartWall + (k * 1000 - base) / 1e6 <= fromWall) from = k;
                        mux = new MediaMuxer(file, MediaMuxer.OutputFormat.MUXER_OUTPUT_MPEG_4);
                        if (hint != 0) mux.setOrientationHint(hint);
                        track = mux.addTrack(outFmt);
                        mux.start();
                        MediaCodec.BufferInfo bi = new MediaCodec.BufferInfo();
                        for (Object[] f : ring) {
                            long p = (Long) f[1];
                            if (p < from) continue;
                            byte[] d = (byte[]) f[0];
                            bi.set(0, d.length, p, (Integer) f[2]);
                            mux.writeSampleData(track, ByteBuffer.wrap(d), bi);
                            pts.add(p);
                            bytes += d.length;
                        }
                        waitKey = false;
                    }
                    ringClear();
                    rec = true;
                    if (mode != 2 && waitKey) syncFrame();
                } catch (Exception e) { err[0] = e; }
                l.countDown();
            }
        });
        l.await();
        if (err[0] != null) throw err[0];
        if (mode == 2) h.post(new Runnable() {
            public void run() {
                try { prev = null; highSpeed(null); } catch (Throwable e) { fail("Zpomalené snímání nejde spustit: " + e.getMessage()); }
            }
        });
    }

    /** ⏹ – uzavře MP4 (na vlákně kodéru, aby se nezapisovalo současně). Vrací časy snímků (µs) v pořadí. Způsob 2: zpět na náhled. */
    long[] stopRec() throws Exception {
        final Exception[] err = new Exception[1];
        final long[][] out = new long[1][];
        final java.util.concurrent.CountDownLatch l = new java.util.concurrent.CountDownLatch(1);
        hc.post(new Runnable() {
            public void run() {
                rec = false;
                try {
                    long[] a;
                    synchronized (pts) { a = new long[pts.size()]; for (int i = 0; i < a.length; i++) a[i] = pts.get(i); }
                    out[0] = a;
                    if (mux != null) { if (a.length > 0) mux.stop(); mux.release(); }
                } catch (Exception e) { err[0] = e; }
                mux = null;
                l.countDown();
            }
        });
        l.await();
        if (mode == 2 && !closed) h.post(new Runnable() {
            public void run() {
                try { sess = null; preview(); } catch (Throwable e) { fail("Náhled nejde obnovit: " + e.getMessage()); }
            }
        });
        if (err[0] != null) throw err[0];
        return out[0];
    }

    /** Převod času snímku (ns, časy snímače) na hodiny telefonu (ms). */
    double wallMs(long ns) {
        long base = realtime ? recStartEr : recStartNt;
        return recStartWall + (ns - base) / 1e6;
    }

    void fail(String msg) {
        if (closed) return;
        cb.failed(msg);
        close();
    }

    void close() {
        closed = true;
        rec = false;
        new Thread(new Runnable() {
            public void run() {
                try { if (sess != null) sess.close(); } catch (Throwable ignored) { }
                try { if (prev != null) prev.close(); } catch (Throwable ignored) { }
                try { if (cd != null) cd.close(); } catch (Throwable ignored) { }
                try { if (mux != null) { mux.release(); mux = null; } } catch (Throwable ignored) { }
                try { if (mc != null) mc.stop(); } catch (Throwable ignored) { }
                try { if (mc != null) mc.release(); } catch (Throwable ignored) { }
                try { if (es != null) es.release(); } catch (Throwable ignored) { }
                if (gl != null) gl.release();
                try { if (tvSurf != null) tvSurf.release(); } catch (Throwable ignored) { }
                if (ht != null) ht.quitSafely();
                if (ct != null) ct.quitSafely();
            }
        }).start();
    }
}
