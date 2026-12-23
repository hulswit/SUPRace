package cz.supzavody.fotofinis;

import android.content.Context;
import android.net.ConnectivityManager;
import android.util.Base64;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.File;
import java.io.FileInputStream;
import java.io.FileOutputStream;
import java.io.RandomAccessFile;
import java.util.Locale;

/**
 * 0.14 (2.9.73): video k foto finiši na vyžádání. Pás se posílá hned po záznamu (camAppStrip), video (desítky MB) až tlačítkem
 * ⬆ Nahrát video – po částech (camAppVideo + camChunk), po výpadku naváže tam, kde server skončil.
 * Ke každému záznamu <uid>.mp4 patří <uid>.json: časy snímků ve videu (vt, s – snímky odpovídají sloupcům pásu), čas, rozjížďka, stav.
 */
class VideoUp {
    static final int PART = 1024 * 1024;

    interface Progress { void at(long done, long total); }

    static File meta(File dir, String uid) { return new File(dir, uid + ".json"); }

    static JSONObject read(File dir, String uid) {
        try {
            File f = meta(dir, uid);
            if (!f.isFile()) return new JSONObject();
            byte[] b = new byte[(int) f.length()];
            FileInputStream in = new FileInputStream(f);
            try { int n = 0; while (n < b.length) { int k = in.read(b, n, b.length - n); if (k < 0) break; n += k; } } finally { in.close(); }
            return new JSONObject(new String(b, "UTF-8"));
        } catch (Exception e) { return new JSONObject(); }
    }

    static void write(File dir, String uid, JSONObject j) {
        try {
            FileOutputStream o = new FileOutputStream(meta(dir, uid));
            try { o.write(j.toString().getBytes("UTF-8")); } finally { o.close(); }
        } catch (Exception ignored) { }
    }

    /** Placená (mobilní) data – video se pak nahrává jen po potvrzení. */
    static boolean metered(Context c) {
        try {
            ConnectivityManager cm = (ConnectivityManager) c.getSystemService(Context.CONNECTIVITY_SERVICE);
            return cm != null && cm.isActiveNetworkMetered();
        } catch (Exception e) { return false; }
    }

    static String mb(long b) { return String.format(Locale.US, "%.1f", b / 1048576.0).replace('.', ','); }

    /** Nahraje video záznamu. Pás už musí být na serveru (stejné uid). Vrací popis rozjížďky / stav. */
    static void upload(Api api, File dir, String uid, Progress p) throws Exception {
        File f = new File(dir, uid + ".mp4");
        if (!f.isFile() || f.length() < 100) throw new Exception("Video záznamu už v telefonu není.");
        JSONObject m = read(dir, uid);
        long size = f.length();
        JSONObject args = new JSONObject().put("race_id", api.raceId).put("uid", uid).put("size", size).put("mime", "video/mp4");
        JSONArray vt = m.optJSONArray("vt");
        if (vt != null) args.put("vt", vt);
        JSONObject r = (JSONObject) api.call("camAppVideo", args, 60000);
        int id = r.getInt("id");
        RandomAccessFile raf = new RandomAccessFile(f, "r");
        try {
            byte[] buf = new byte[PART];
            int stuck = 0;
            while (r.isNull("url")) {
                long off = r.getLong("received");
                p.at(off, size);
                raf.seek(off);
                int n = raf.read(buf, 0, (int) Math.min(PART, size - off));
                if (n <= 0) throw new Exception("Čtení videa selhalo.");
                JSONObject a = new JSONObject().put("race_id", api.raceId).put("id", id).put("offset", off)
                        .put("b64", Base64.encodeToString(buf, 0, n, Base64.NO_WRAP));
                r = (JSONObject) api.call("camChunk", a, 120000);
                if (r.getLong("received") <= off) { if (++stuck > 3) throw new Exception("Server video nepřijímá."); } else stuck = 0;
            }
        } finally { raf.close(); }
        p.at(size, size);
        m.put("video", true);
        write(dir, uid, m);
    }
}
