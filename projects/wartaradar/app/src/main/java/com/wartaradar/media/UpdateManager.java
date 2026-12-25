package com.wartaradar.media;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.DialogInterface;
import android.content.Intent;
import android.content.SharedPreferences;
import android.net.Uri;
import android.text.TextUtils;
import android.widget.Toast;
import org.json.JSONObject;

/* JADX INFO: loaded from: classes2.dex */
public final class UpdateManager {
    private static final String EXPECTED_PACKAGE = "com.wartaradar.media";
    private static final String PREFS = "wartaradar_update";
    private static final long REMIND_INTERVAL_MS = 86400000;

    private UpdateManager() {
    }

    public static void check(final Activity activity, ApiClient api) {
        if (activity == null || activity.isFinishing() || api == null) {
            return;
        }
        api.checkAppVersion(new ApiClient.JsonCallback() { // from class: com.wartaradar.media.UpdateManager.1
            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onSuccess(JSONObject data) {
                UpdateManager.showIfNeeded(activity, data);
            }

            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onError(String message, int httpCode) {
            }
        });
    }

    /* JADX INFO: Access modifiers changed from: private */
    public static void showIfNeeded(final Activity activity, JSONObject data) {
        if (activity.isFinishing() || data == null) {
            return;
        }
        String pkg = data.optString("package", "com.wartaradar.media");
        if (!TextUtils.isEmpty(pkg) && !"com.wartaradar.media".equals(pkg)) {
            return;
        }
        final int remoteCode = data.optInt("version_code", 0);
        String remoteName = data.optString("version", "");
        final String apkUrl = data.optString("apk_url", "");
        String notes = data.optString("notes", "");
        boolean mandatory = data.optBoolean("mandatory", false);
        // Bandingkan dengan versi terpasang (BuildConfig), bukan angka tetap.
        if (remoteCode <= BuildConfig.VERSION_CODE || TextUtils.isEmpty(apkUrl)) {
            return;
        }
        final SharedPreferences prefs = activity.getApplicationContext().getSharedPreferences(PREFS, 0);
        if (!mandatory && prefs.getInt("skipped_code", 0) == remoteCode) {
            long skippedAt = prefs.getLong("skipped_at", 0L);
            if (System.currentTimeMillis() - skippedAt < REMIND_INTERVAL_MS) {
                return;
            }
        }
        StringBuilder msg = new StringBuilder();
        msg.append("Versi ").append(TextUtils.isEmpty(remoteName) ? String.valueOf(remoteCode) : remoteName).append(" sudah tersedia. Versi terpasang: ").append(BuildConfig.VERSION_NAME).append(".");
        if (!TextUtils.isEmpty(notes)) {
            msg.append("\n\n").append(notes);
        }
        if (mandatory) {
            msg.append("\n\nPembaruan ini wajib dipasang untuk melanjutkan.");
        }
        msg.append("\n\nTekan \"Perbarui Sekarang\" untuk membuka tautan unduhan APK di browser, lalu pasang seperti biasa.");
        AlertDialog.Builder b = new AlertDialog.Builder(activity).setTitle(mandatory ? "Pembaruan Wajib" : "Pembaruan Tersedia").setMessage(msg.toString()).setCancelable(!mandatory).setPositiveButton("Perbarui Sekarang", new DialogInterface.OnClickListener() { // from class: com.wartaradar.media.UpdateManager$$ExternalSyntheticLambda0
            @Override // android.content.DialogInterface.OnClickListener
            public final void onClick(DialogInterface dialogInterface, int i) {
                UpdateManager.openUrl(activity, apkUrl);
            }
        });
        if (!mandatory) {
            b.setNegativeButton("Nanti", new DialogInterface.OnClickListener() { // from class: com.wartaradar.media.UpdateManager$$ExternalSyntheticLambda1
                @Override // android.content.DialogInterface.OnClickListener
                public final void onClick(DialogInterface dialogInterface, int i) {
                    prefs.edit().putInt("skipped_code", remoteCode).putLong("skipped_at", System.currentTimeMillis()).apply();
                }
            });
        }
        b.show();
    }

    /* JADX INFO: Access modifiers changed from: private */
    public static void openUrl(Activity activity, String url) {
        try {
            Intent i = new Intent("android.intent.action.VIEW", Uri.parse(url));
            activity.startActivity(i);
        } catch (Exception e) {
            Toast.makeText(activity, "Tidak dapat membuka tautan unduhan: " + url, 1).show();
        }
    }
}
