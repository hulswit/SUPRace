package cz.supzavody.fotofinis;

import android.media.MediaCodec;
import android.media.MediaExtractor;
import android.media.MediaFormat;
import android.os.SystemClock;
import android.view.Surface;

import java.util.concurrent.TimeUnit;

/**
 * 0.6: pás foto finiše z natočeného MP4 – dekodér posílá snímky jeden po druhém do LineGl (cílová čára → sloupec).
 * Vrací LineGl se sloupci a časy snímků z dekodéru (µs × 1000).
 */
class StripMaker {
    interface Progress { void at(int done, int total); }

    static LineGl make(String path, int w, int h, float[] line, int n, int total, float[] live, Progress pr) throws Exception {
        LineGl g = new LineGl(w, h, line[0], line[1], line[2], line[3], n, Math.max(total + 10, 100), live);
        Surface s = g.start("pas");
        MediaExtractor ex = new MediaExtractor();
        MediaCodec dc = null;
        try {
            ex.setDataSource(path);
            int tr = -1;
            MediaFormat f = null;
            for (int i = 0; i < ex.getTrackCount(); i++) {
                MediaFormat x = ex.getTrackFormat(i);
                String m = x.getString(MediaFormat.KEY_MIME);
                if (m != null && m.startsWith("video/")) { tr = i; f = x; break; }
            }
            if (tr < 0) throw new Exception("Video nemá obrazovou stopu.");
            ex.selectTrack(tr);
            dc = MediaCodec.createDecoderByType(f.getString(MediaFormat.KEY_MIME));
            // 0.17: video od 0.15 má v hlavičce otočení (jako náhled) – dekodér by snímky otočil, pás se ale skládá z neotočených
            // snímků podle matice náhledu (čára v souřadnicích náhledu) → otočení vypnout
            f.setInteger("rotation-degrees", 0);
            dc.configure(f, s, null, 0);
            dc.start();
            MediaCodec.BufferInfo bi = new MediaCodec.BufferInfo();
            boolean inEos = false, outEos = false;
            long t0 = SystemClock.elapsedRealtime();
            int shown = 0;
            while (!outEos) {
                if (SystemClock.elapsedRealtime() - t0 > 180000) throw new Exception("Skládání pásu trvá příliš dlouho.");
                if (!inEos) {
                    int ii = dc.dequeueInputBuffer(2000);
                    if (ii >= 0) {
                        int sz = ex.readSampleData(dc.getInputBuffer(ii), 0);
                        if (sz < 0) { dc.queueInputBuffer(ii, 0, 0, 0, MediaCodec.BUFFER_FLAG_END_OF_STREAM); inEos = true; }
                        else { dc.queueInputBuffer(ii, 0, sz, ex.getSampleTime(), 0); ex.advance(); }
                    }
                }
                int oi = dc.dequeueOutputBuffer(bi, 2000);
                if (oi >= 0) {
                    boolean eos = (bi.flags & MediaCodec.BUFFER_FLAG_END_OF_STREAM) != 0, show = bi.size > 0;
                    dc.releaseOutputBuffer(oi, show);
                    if (show) { g.avail.tryAcquire(1000, TimeUnit.MILLISECONDS); shown++; if (pr != null && shown % 24 == 0) pr.at(g.frames, total); }
                    if (eos) outEos = true;
                }
            }
            if (g.err != null) throw new Exception("OpenGL: " + g.err);
            return g;
        } catch (Exception e) {
            g.release();
            throw e;
        } finally {
            if (dc != null) { try { dc.stop(); } catch (Throwable ignored) { } try { dc.release(); } catch (Throwable ignored) { } }
            ex.release();
        }
    }
}
