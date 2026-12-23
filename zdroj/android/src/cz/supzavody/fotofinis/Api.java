package cz.supzavody.fotofinis;

import android.content.SharedPreferences;
import android.os.SystemClock;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.Collections;
import java.util.Comparator;
import java.util.List;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

/**
 * 0.6: spojení se závodní aplikací (api.php): přihlášení PINem časomíry (relace v cookie sup2 + CSRF token), volání funkcí, hodiny proti serveru.
 * PIN se v telefonu neukládá – jen token relace (platí do konce platnosti PINu), adresa a název závodu.
 */
class Api {
    static class Err extends Exception {
        final String code;
        Err(String code, String msg) { super(msg); this.code = code; }
    }

    final SharedPreferences prefs;
    String base = "", cookie = "", csrf = "", raceId = "", raceName = "", raceSlug = "";
    /** Posun serveru proti hodinám telefonu (ms, server = telefon + off) a přesnost; err < 0 = neměřeno. */
    volatile double off = 0, err = -1;
    volatile long syncedAt = 0;

    Api(SharedPreferences p) {
        prefs = p;
        base = p.getString("url", "");
        cookie = p.getString("cookie", "");
        csrf = p.getString("csrf", "");
        raceId = p.getString("race_id", "");
        raceName = p.getString("race_name", "");
        raceSlug = p.getString("race_slug", "");
    }

    boolean loggedIn() { return !cookie.isEmpty() && !raceId.isEmpty(); }

    void save() {
        prefs.edit().putString("url", base).putString("cookie", cookie).putString("csrf", csrf).putString("race_id", raceId)
                .putString("race_name", raceName).putString("race_slug", raceSlug).apply();
    }

    void logout() { cookie = ""; csrf = ""; raceId = ""; raceName = ""; raceSlug = ""; save(); }

    /** Adresa webu závodů bez souboru (…/administrace, …/casomira.php → kořen). */
    static String norm(String in) throws Exception {
        String s = in.trim();
        if (s.isEmpty()) throw new Err("URL", "Zadejte adresu závodní aplikace.");
        if (!s.startsWith("http")) s = "https://" + s;
        URL u = new URL(s);
        String path = u.getPath();
        if (path.endsWith(".php") || path.endsWith("/administrace") || path.endsWith("/administrace/")) {
            path = path.substring(0, path.lastIndexOf('/', path.endsWith("/") ? path.length() - 2 : path.length() - 1));
        }
        if (path.endsWith("/")) path = path.substring(0, path.length() - 1);
        return u.getProtocol() + "://" + u.getAuthority() + path;
    }

    static String read(InputStream is) throws Exception {
        if (is == null) return "";
        ByteArrayOutputStream bo = new ByteArrayOutputStream();
        byte[] buf = new byte[8192];
        int n;
        while ((n = is.read(buf)) > 0) bo.write(buf, 0, n);
        is.close();
        return bo.toString("UTF-8");
    }

    /** Volání funkce API; vrací res (JSONObject / JSONArray / null). */
    Object call(String fn, JSONObject args, int timeoutMs) throws Exception {
        if (base.isEmpty()) throw new Err("URL", "Chybí adresa závodní aplikace.");
        HttpURLConnection c = (HttpURLConnection) new URL(base + "/api.php").openConnection();
        try {
            c.setConnectTimeout(10000);
            c.setReadTimeout(timeoutMs);
            c.setDoOutput(true);
            c.setRequestMethod("POST");
            c.setRequestProperty("Content-Type", "application/json");
            c.setRequestProperty("X-Sup", "2");
            c.setRequestProperty("X-Lang", "cs");
            if (!csrf.isEmpty()) c.setRequestProperty("X-CSRF-Token", csrf);
            if (!cookie.isEmpty()) c.setRequestProperty("Cookie", "sup2=" + cookie);
            JSONObject body = new JSONObject();
            body.put("fn", fn);
            body.put("args", args == null ? new JSONObject() : args);
            byte[] b = body.toString().getBytes("UTF-8");
            c.setFixedLengthStreamingMode(b.length);
            OutputStream os = c.getOutputStream();
            os.write(b);
            os.close();
            int code = c.getResponseCode();
            // nová relace po přihlášení
            List<String> sc = c.getHeaderFields().get("Set-Cookie");
            if (sc != null) for (String h : sc) {
                Matcher m = Pattern.compile("(?:^|;\\s*)sup2=([^;]*)").matcher(h);
                if (m.find()) cookie = m.group(1);
            }
            String txt = read(code < 400 ? c.getInputStream() : c.getErrorStream());
            JSONObject d;
            try { d = new JSONObject(txt); } catch (Exception e) { throw new Err("NET", "Server neodpověděl (HTTP " + code + ")."); }
            if (!d.optBoolean("ok")) throw new Err(d.optString("code", "SERVER"), d.optString("error", "Chyba serveru"));
            return d.opt("res");
        } finally {
            c.disconnect();
        }
    }

    Object call(String fn, JSONObject args) throws Exception { return call(fn, args, 30000); }

    /** Závody s platným PINem: [slug, název]. */
    List<String[]> races() throws Exception {
        JSONArray a = (JSONArray) call("pinRaces", null);
        List<String[]> out = new ArrayList<String[]>();
        for (int i = 0; i < a.length(); i++) out.add(new String[]{a.getJSONObject(i).getString("slug"), a.getJSONObject(i).getString("name")});
        return out;
    }

    void login(String slug, String pin) throws Exception {
        cookie = ""; csrf = "";
        JSONObject me = (JSONObject) call("loginPin", new JSONObject().put("slug", slug).put("pin", pin.trim()));
        csrf = me.getString("csrf");
        JSONObject r = me.getJSONObject("race");
        raceId = r.getString("id"); raceName = r.getString("name"); raceSlug = r.getString("slug");
        save();
    }

    /** Změnil se závod od rev? {rev, changed 0/1} (timingPoll – levné, kvůli automatickému natáčení). */
    long[] poll(long rev) throws Exception {
        JSONObject r = (JSONObject) call("timingPoll", new JSONObject().put("race_id", raceId).put("rev", rev), 10000);
        return new long[]{r.getLong("rev"), r.optBoolean("changed") ? 1 : 0};
    }

    /** Rozjížďky závodu: [id, popis, hotová 0/1, start (ms serveru nebo "")]. */
    List<String[]> heats() throws Exception {
        JSONArray a = (JSONArray) call("camHeats", new JSONObject().put("race_id", raceId));
        List<String[]> out = new ArrayList<String[]>();
        for (int i = 0; i < a.length(); i++) {
            JSONObject h = a.getJSONObject(i);
            out.add(new String[]{h.getString("id"), h.getString("label"), h.optBoolean("done") ? "1" : "0", h.isNull("at") ? "" : String.valueOf(h.optLong("at"))});
        }
        return out;
    }

    /** 0.19: dojezdy klepnuté v časomíře: {čas serveru, první (−1), poslední (−1), počet, závodníků}. */
    long[] ping(String startId) throws Exception {
        JSONObject r = (JSONObject) call("camPing", new JSONObject().put("race_id", raceId).put("start_id", startId), 8000);
        return new long[]{r.getLong("now"), r.isNull("first") ? -1 : r.getLong("first"), r.isNull("last") ? -1 : r.getLong("last"), r.optInt("n"), r.optInt("of")};
    }

    /** Hodiny proti serveru (cas.php): 12 dotazů, nejrychlejší třetina, medián posunu, přesnost = min. odezva / 2. */
    void syncClock() throws Exception {
        Pattern pt = Pattern.compile("\"t\"\\s*:\\s*(\\d+)");
        List<double[]> sm = new ArrayList<double[]>();
        for (int i = 0; i < 13; i++) {
            long t0 = SystemClock.elapsedRealtimeNanos();
            long w0 = System.currentTimeMillis();
            HttpURLConnection c = (HttpURLConnection) new URL(base + "/cas.php?r=" + i).openConnection();
            c.setConnectTimeout(5000); c.setReadTimeout(5000); c.setUseCaches(false);
            int code = c.getResponseCode();
            String body = read(code < 400 ? c.getInputStream() : c.getErrorStream());
            long t1 = SystemClock.elapsedRealtimeNanos();
            c.disconnect();
            Matcher m = pt.matcher(body);
            if (code != 200 || !m.find()) throw new Err("CLOCK", "Server neodpověděl časem (HTTP " + code + ").");
            if (i == 0) continue;
            double rtt = (t1 - t0) / 1e6;
            sm.add(new double[]{rtt, Long.parseLong(m.group(1)) - (w0 + rtt / 2)});
            Thread.sleep(80);
        }
        Collections.sort(sm, new Comparator<double[]>() { public int compare(double[] a, double[] b) { return Double.compare(a[0], b[0]); } });
        int k = Math.max(3, sm.size() / 3);
        double[] o = new double[k];
        for (int i = 0; i < k; i++) o[i] = sm.get(i)[1];
        Arrays.sort(o);
        off = o[k / 2];
        err = sm.get(0)[0] / 2;
        syncedAt = SystemClock.elapsedRealtime();
    }
}
