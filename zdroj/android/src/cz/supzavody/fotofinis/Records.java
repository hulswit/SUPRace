package cz.supzavody.fotofinis;

import android.content.Context;
import android.util.Base64;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.File;
import java.io.FileInputStream;
import java.util.ArrayList;
import java.util.Collections;
import java.util.Comparator;
import java.util.HashMap;
import java.util.List;
import java.util.Map;

/**
 * 0.15 (2.9.74): uložené záznamy v telefonu – ke každému záznamu <uid>.mp4 (video), <uid>.jpg (pás foto finiše) a <uid>.json (údaje:
 * čas, rozjížďka, závod, klip pro odeslání pásu, vt pro video, stav odeslání). Seznam, úklid (nejdřív záznamy s videem na serveru)
 * a odeslání pásu kdykoli později – i k jiné rozjížďce.
 */
class Records {
    static final int KEEP = 50;

    static class Rec {
        String uid;
        File mp4, jpg;
        JSONObject m;
        long time;   // serverový čas začátku (ms), u starších záznamů čas souboru

        boolean sent() { return m.optBoolean("sent"); }
        boolean video() { return m.optBoolean("video"); }
        boolean hasVideo() { return mp4.isFile() && mp4.length() > 100; }
        String race() { return m.optString("race_id", ""); }
        String heatLabel() { String h = m.optString("heat_label", ""); return h.isEmpty() ? m.optString("heat_name", "") : h; }
    }

    static File dir(Context c) {
        File d = new File(c.getFilesDir(), "zaznamy");
        if (!d.isDirectory()) d.mkdirs();
        return d;
    }

    /** Všechny záznamy, nejnovější první. */
    static List<Rec> list(Context c) {
        File d = dir(c);
        Map<String, Rec> by = new HashMap<String, Rec>();
        File[] fs = d.listFiles();
        if (fs != null) for (File f : fs) {
            String n = f.getName();
            int dot = n.lastIndexOf('.');
            if (dot <= 0) continue;
            String uid = n.substring(0, dot), ext = n.substring(dot + 1);
            if (!ext.equals("mp4") && !ext.equals("json") && !ext.equals("jpg")) continue;
            Rec r = by.get(uid);
            if (r == null) {
                r = new Rec(); r.uid = uid; r.mp4 = new File(d, uid + ".mp4"); r.jpg = new File(d, uid + ".jpg");
                by.put(uid, r);
            }
        }
        List<Rec> out = new ArrayList<Rec>();
        for (Rec r : by.values()) {
            r.m = VideoUp.read(d, r.uid);
            if (!r.hasVideo() && !r.jpg.isFile()) { VideoUp.meta(d, r.uid).delete(); continue; }   // zbytek smazaného záznamu
            r.time = r.m.optLong("started_at", r.hasVideo() ? r.mp4.lastModified() : r.jpg.lastModified());
            out.add(r);
        }
        Collections.sort(out, new Comparator<Rec>() { public int compare(Rec a, Rec b) { return Long.compare(b.time, a.time); } });
        return out;
    }

    static long bytes(List<Rec> l) {
        long b = 0;
        for (Rec r : l) b += (r.hasVideo() ? r.mp4.length() : 0) + (r.jpg.isFile() ? r.jpg.length() : 0);
        return b;
    }

    static void delete(Context c, String uid) {
        File d = dir(c);
        new File(d, uid + ".mp4").delete();
        new File(d, uid + ".jpg").delete();
        VideoUp.meta(d, uid).delete();
    }

    /** Ponechat nejvýš KEEP záznamů: mazat nejdřív nejstarší s videem už na serveru, pak nejstarší ostatní (neodeslaný pás až nakonec). */
    static void prune(Context c) {
        List<Rec> l = list(c);
        if (l.size() <= KEEP) return;
        List<Rec> order = new ArrayList<Rec>(l);
        Collections.sort(order, new Comparator<Rec>() {
            int rank(Rec r) { return r.video() ? 0 : r.sent() ? 1 : 2; }
            public int compare(Rec a, Rec b) { int x = rank(a) - rank(b); return x != 0 ? x : Long.compare(a.time, b.time); }
        });
        for (int i = 0; i < l.size() - KEEP; i++) delete(c, order.get(i).uid);
    }

    static byte[] readAll(File f) throws Exception {
        byte[] b = new byte[(int) f.length()];
        FileInputStream in = new FileInputStream(f);
        try { int n = 0; while (n < b.length) { int k = in.read(b, n, b.length - n); if (k < 0) break; n += k; } } finally { in.close(); }
        return b;
    }

    /** Odeslat pás záznamu (k rozjížďce startId, nebo bez ní). Vrací popis rozjížďky ze serveru. */
    static String sendStrip(Api api, File d, String uid, String startId, String heatLabel) throws Exception {
        JSONObject m = VideoUp.read(d, uid);
        JSONObject clip = m.optJSONObject("clip");
        File jpg = new File(d, uid + ".jpg");
        if (clip == null || !jpg.isFile()) throw new Exception("Záznam nemá uložený pás (natočeno starší verzí aplikace).");
        if (!api.loggedIn()) throw new Exception("Přihlaste se PINem časomíry.");
        String rid = m.optString("race_id", "");
        if (!rid.isEmpty() && !rid.equals(api.raceId)) throw new Exception("Záznam je z jiného závodu (" + m.optString("race_name", "") + ").");
        JSONObject args = new JSONObject().put("race_id", api.raceId).put("clip", clip).put("mime", "image/jpeg")
                .put("b64", Base64.encodeToString(readAll(jpg), Base64.NO_WRAP));
        if (startId != null) args.put("start_id", startId);
        JSONObject r = (JSONObject) api.call("camAppStrip", args, 120000);
        String h = r.optString("heat", "");
        m.put("sent", true).put("race_id", api.raceId).put("race_name", api.raceName).put("heat_label", h.isEmpty() ? (heatLabel == null ? "" : heatLabel) : h);
        if (startId != null) m.put("heat", startId);
        VideoUp.write(d, uid, m);
        return h;
    }

    /** Stav záznamů na serveru (pás, video) – opraví údaje v telefonu (např. po přeinstalaci aplikace). */
    static void refresh(Api api, Context c, List<Rec> l) throws Exception {
        if (!api.loggedIn() || l.isEmpty()) return;
        JSONArray uids = new JSONArray();
        for (Rec r : l) if (r.race().isEmpty() || r.race().equals(api.raceId)) uids.put(r.uid);
        if (uids.length() == 0) return;
        JSONArray st = (JSONArray) api.call("camAppStatus", new JSONObject().put("race_id", api.raceId).put("uids", uids));
        Map<String, JSONObject> by = new HashMap<String, JSONObject>();
        for (int i = 0; i < st.length(); i++) by.put(st.getJSONObject(i).getString("uid"), st.getJSONObject(i));
        File d = dir(c);
        for (Rec r : l) {
            if (!r.race().isEmpty() && !r.race().equals(api.raceId)) continue;
            JSONObject s = by.get(r.uid);
            boolean sent = s != null && s.optBoolean("strip"), video = s != null && s.optBoolean("video");
            long recv = s != null && !video && s.optLong("size") == (r.hasVideo() ? r.mp4.length() : -1) ? s.optLong("received") : 0;
            if (sent != r.sent() || video != r.video() || recv != r.m.optLong("received")) {
                r.m.put("sent", sent).put("video", video).put("received", recv);
                if (sent && r.race().isEmpty()) r.m.put("race_id", api.raceId).put("race_name", api.raceName);
                VideoUp.write(d, r.uid, r.m);
            }
        }
    }
}
