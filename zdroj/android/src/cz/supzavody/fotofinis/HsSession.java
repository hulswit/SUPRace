package cz.supzavody.fotofinis;

import android.hardware.camera2.CameraCaptureSession;
import android.hardware.camera2.CameraDevice;
import android.hardware.camera2.CaptureRequest;
import android.os.Build;
import android.os.Handler;
import android.util.Range;
import android.view.Surface;

import java.lang.reflect.Constructor;
import java.util.ArrayList;
import java.util.List;
import java.util.concurrent.Executor;

/**
 * 0.11: zpomalené snímání se „session parametry“ (Android 9+, SessionConfiguration): rozsah snímků/s se telefonu předá už při nastavení
 * snímání. Starší cesta (createConstrainedHighSpeedCaptureSession) ho nepředá – LG G8 pak snímá jen ~15 dávek/s (30–60 snímků/s místo 120–240).
 * Aplikace se překládá proti Androidu 6, proto reflexí; když nejde, použije se stará cesta. Vrací true = se session parametry.
 */
class HsSession {
    static boolean create(CameraDevice cd, List<Surface> outs, int fpsLo, int fps, CameraCaptureSession.StateCallback cb, final Handler h) throws Exception {
        if (Build.VERSION.SDK_INT >= 28) {
            try {
                Class<?> ocC = Class.forName("android.hardware.camera2.params.OutputConfiguration");
                Constructor<?> oc = ocC.getConstructor(Surface.class);
                List<Object> ocs = new ArrayList<Object>();
                for (Surface s : outs) ocs.add(oc.newInstance(s));
                Class<?> scC = Class.forName("android.hardware.camera2.params.SessionConfiguration");
                Executor ex = new Executor() { public void execute(Runnable r) { h.post(r); } };
                Object sc = scC.getConstructor(int.class, List.class, Executor.class, CameraCaptureSession.StateCallback.class)
                        .newInstance(1 /* SESSION_HIGH_SPEED */, ocs, ex, cb);
                CaptureRequest.Builder p = cd.createCaptureRequest(CameraDevice.TEMPLATE_RECORD);
                p.set(CaptureRequest.CONTROL_AE_TARGET_FPS_RANGE, new Range<Integer>(fpsLo, fps));
                scC.getMethod("setSessionParameters", CaptureRequest.class).invoke(sc, p.build());
                CameraDevice.class.getMethod("createCaptureSession", scC).invoke(cd, sc);
                return true;
            } catch (Throwable ignored) { }
        }
        cd.createConstrainedHighSpeedCaptureSession(outs, cb, h);
        return false;
    }

    /** Klíče, které telefon bere jako session parametry (Android 9+), pro výpis v testu. */
    static String sessionKeys(android.hardware.camera2.CameraCharacteristics c) {
        if (Build.VERSION.SDK_INT < 28) return "";
        try {
            @SuppressWarnings("unchecked")
            List<CaptureRequest.Key<?>> k = (List<CaptureRequest.Key<?>>) android.hardware.camera2.CameraCharacteristics.class.getMethod("getAvailableSessionKeys").invoke(c);
            if (k == null || k.isEmpty()) return "žádné";
            StringBuilder sb = new StringBuilder();
            for (CaptureRequest.Key<?> x : k) sb.append(sb.length() > 0 ? ", " : "").append(x.getName().replace("android.", ""));
            return sb.toString();
        } catch (Throwable e) { return "?"; }
    }
}
