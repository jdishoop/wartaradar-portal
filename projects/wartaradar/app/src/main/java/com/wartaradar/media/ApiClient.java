package com.wartaradar.media;

import android.content.Context;
import android.database.Cursor;
import android.net.Uri;
import android.os.Handler;
import android.os.Looper;
import android.text.TextUtils;
import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.net.URLEncoder;
import java.nio.charset.StandardCharsets;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import org.json.JSONObject;

/* JADX INFO: loaded from: classes2.dex */
public class ApiClient {
    private static final int DEFAULT_TIMEOUT_MS = 30000;
    private static final int UPLOAD_TIMEOUT_MS = 120000;
    private final Context appContext;
    private final ExecutorService executor = Executors.newFixedThreadPool(3);
    private final Handler main = new Handler(Looper.getMainLooper());
    private final SessionManager session;

    public interface JsonCallback {
        void onError(String str, int i);

        void onSuccess(JSONObject jSONObject);
    }

    public static class ApiException extends Exception {
        public final int code;

        public ApiException(String message, int code) {
            super(message);
            this.code = code;
        }
    }

    public ApiClient(Context context, SessionManager session) {
        this.appContext = context.getApplicationContext();
        this.session = session;
    }

    public void login(String serverUrl, String username, String password, String deviceName, JsonCallback cb) {
        this.session.setServerUrl(serverUrl);
        JSONObject body = new JSONObject();
        try {
            body.put("username", username);
            body.put("password", password);
            body.put("device_name", deviceName);
        } catch (Exception e) {
        }
        call("POST", "/auth/login", body, "", cb);
    }

    public void logout(String token, JsonCallback cb) {
        call("POST", "/auth/logout", new JSONObject(), token == null ? "" : token, cb);
    }

    public void me(JsonCallback cb) {
        call("GET", "/auth/me", null, null, cb);
    }

    public void profile(JsonCallback cb) {
        call("GET", "/profile", null, null, cb);
    }

    public void listSuratTugas(JsonCallback cb) {
        call("GET", "/surat-tugas", null, null, cb);
    }

    public void getCategories(JsonCallback cb) {
        call("GET", "/categories", null, null, cb);
    }

    public void listPosts(int page, String search, String status, JsonCallback cb) {
        StringBuilder path = new StringBuilder("/posts?page=").append(page).append("&per_page=20");
        if (!TextUtils.isEmpty(status)) {
            path.append("&status=").append(encode(status));
        }
        if (!TextUtils.isEmpty(search)) {
            path.append("&search=").append(encode(search));
        }
        call("GET", path.toString(), null, null, cb);
    }

    public void getPost(int id, JsonCallback cb) {
        call("GET", "/posts/" + id, null, null, cb);
    }

    public void savePost(JSONObject body, JsonCallback cb) {
        call("POST", "/posts", body, null, cb);
    }

    public void deletePost(int id, JsonCallback cb) {
        call("POST", "/posts/" + id + "/delete", new JSONObject(), null, cb);
    }

    public void listPodcastSeries(JsonCallback cb) {
        call("GET", "/podcast/series", null, null, cb);
    }

    public void savePodcast(JSONObject body, JsonCallback cb) {
        call("POST", "/podcast", body, null, cb);
    }

    public void checkAppVersion(JsonCallback cb) {
        call("GET", "/app/version", null, "", cb);
    }

    private void call(final String method, final String path, final JSONObject body, final String authToken, final JsonCallback cb) {
        this.executor.execute(new Runnable() { // from class: com.wartaradar.media.ApiClient$$ExternalSyntheticLambda4
            @Override // java.lang.Runnable
            public final void run() {
                ApiClient.this.lambda$call$3(method, path, body, authToken, cb);
            }
        });
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$call$3(String method, String path, JSONObject body, String authToken, final JsonCallback cb) {
        try {
            final JSONObject res = execute(method, path, body, authToken);
            this.main.post(new Runnable() { // from class: com.wartaradar.media.ApiClient$$ExternalSyntheticLambda5
                @Override // java.lang.Runnable
                public final void run() {
                    cb.onSuccess(res);
                }
            });
        } catch (ApiException e) {
            this.main.post(new Runnable() { // from class: com.wartaradar.media.ApiClient$$ExternalSyntheticLambda6
                @Override // java.lang.Runnable
                public final void run() {
                    ApiClient.JsonCallback jsonCallback = cb;
                    ApiClient.ApiException apiException = e;
                    jsonCallback.onError(apiException.getMessage(), apiException.code);
                }
            });
        } catch (Exception e2) {
            this.main.post(new Runnable() { // from class: com.wartaradar.media.ApiClient$$ExternalSyntheticLambda7
                @Override // java.lang.Runnable
                public final void run() {
                    cb.onError("Terjadi kesalahan tak terduga: " + e2.getMessage(), 0);
                }
            });
        }
    }

    private JSONObject execute(String method, String path, JSONObject body, String authToken) throws ApiException {
        HttpURLConnection conn = null;
        try {
            try {
                try {
                    URL url = new URL(this.session.getServerUrl() + "/wp-json/wartaradar/v1" + path);
                    HttpURLConnection conn2 = (HttpURLConnection) url.openConnection();
                    conn2.setRequestMethod(method);
                    conn2.setConnectTimeout(20000);
                    conn2.setReadTimeout(DEFAULT_TIMEOUT_MS);
                    conn2.setRequestProperty("Accept", "application/json");
                    String token = authToken == null ? this.session.getToken() : authToken;
                    if (!TextUtils.isEmpty(token)) {
                        conn2.setRequestProperty("Authorization", "Bearer " + token);
                        conn2.setRequestProperty("X-WartaRadar-Token", token);
                    }
                    if (body != null) {
                        conn2.setDoOutput(true);
                        conn2.setRequestProperty("Content-Type", "application/json; charset=UTF-8");
                        byte[] payload = body.toString().getBytes(StandardCharsets.UTF_8);
                        conn2.setFixedLengthStreamingMode(payload.length);
                        OutputStream os = conn2.getOutputStream();
                        try {
                            os.write(payload);
                            os.flush();
                            if (os != null) {
                                os.close();
                            }
                        } catch (Throwable th) {
                            if (os != null) {
                                try {
                                    os.close();
                                } catch (Throwable th2) {
                                    th.addSuppressed(th2);
                                }
                            }
                            throw th;
                        }
                    }
                    int code = conn2.getResponseCode();
                    JSONObject jsonResponse = readJsonResponse(conn2, code);
                    if (conn2 != null) {
                        conn2.disconnect();
                    }
                    return jsonResponse;
                } catch (Throwable th3) {
                    if (0 != 0) {
                        conn.disconnect();
                    }
                    throw th3;
                }
            } catch (ApiException e) {
                throw e;
            }
        } catch (Exception e2) {
            throw new ApiException("Tidak dapat terhubung ke server. Periksa koneksi internet dan alamat situs. (" + e2.getMessage() + ")", 0);
        }
    }

    private JSONObject readJsonResponse(HttpURLConnection conn, int code) throws IOException, ApiException {
        InputStream is = (code < 200 || code >= 300) ? conn.getErrorStream() : conn.getInputStream();
        String raw = is != null ? readAllText(is) : "";
        if (raw.startsWith("\ufeff")) {
            raw = raw.substring(1);
        }
        String raw2 = raw.trim();
        JSONObject json = null;
        if (!raw2.isEmpty()) {
            try {
                json = new JSONObject(raw2);
            } catch (Exception e) {
                if (code >= 200 && code < 300) {
                    throw new ApiException("Respons server tidak valid.", code);
                }
            }
        }
        if (code >= 200 && code < 300) {
            return json != null ? json : new JSONObject();
        }
        String msg = null;
        if (json != null && !json.isNull("message")) {
            msg = json.optString("message", "");
        }
        if (TextUtils.isEmpty(msg)) {
            if (code == 401) {
                msg = "Sesi berakhir atau tidak valid. Silakan masuk kembali.";
            } else {
                msg = "Permintaan gagal (HTTP " + code + ").";
            }
        }
        throw new ApiException(msg, code);
    }

    private static String readAllText(InputStream is) throws IOException {
        ByteArrayOutputStream out = new ByteArrayOutputStream();
        byte[] buffer = new byte[8192];
        while (true) {
            int n = is.read(buffer);
            if (n != -1) {
                out.write(buffer, 0, n);
            } else {
                is.close();
                return new String(out.toByteArray(), StandardCharsets.UTF_8);
            }
        }
    }

    private static String encode(String value) {
        try {
            return URLEncoder.encode(value, "UTF-8");
        } catch (Exception e) {
            return value;
        }
    }

    public void uploadMedia(Uri uri, JsonCallback cb) {
        uploadMedia(uri, 0, cb);
    }

    public void uploadMedia(final Uri uri, final int categoryId, final JsonCallback cb) {
        this.executor.execute(new Runnable() { // from class: com.wartaradar.media.ApiClient$$ExternalSyntheticLambda0
            @Override // java.lang.Runnable
            public final void run() {
                ApiClient.this.lambda$uploadMedia$7(uri, categoryId, cb);
            }
        });
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$uploadMedia$7(Uri uri, int categoryId, final JsonCallback cb) {
        String ext;
        HttpURLConnection conn = null;
        try {
            try {
                String mime = this.appContext.getContentResolver().getType(uri);
                    if (TextUtils.isEmpty(mime)) {
                        mime = "image/jpeg";
                    }
                    String filename = queryDisplayName(uri);
                    if (TextUtils.isEmpty(filename)) {
                        if (mime.contains("png")) {
                            ext = ".png";
                        } else {
                            ext = mime.contains("webp") ? ".webp" : ".jpg";
                        }
                        filename = "gambar_" + System.currentTimeMillis() + ext;
                    }
                    String filename2 = filename.replace("\"", "").replace("\r", "").replace("\n", "");
                    InputStream is = this.appContext.getContentResolver().openInputStream(uri);
                    try {
                        if (is == null) {
                            throw new ApiException("Berkas gambar tidak dapat dibaca.", 0);
                        }
                        ByteArrayOutputStream out = new ByteArrayOutputStream();
                        byte[] buffer = new byte[8192];
                        while (true) {
                            int n = is.read(buffer);
                            if (n == -1) {
                                break;
                            } else {
                                out.write(buffer, 0, n);
                            }
                        }
                        byte[] fileBytes = out.toByteArray();
                        if (is != null) {
                            is.close();
                        }
                        String boundary = "----WartaRadar" + System.currentTimeMillis();
                        String head = "--" + boundary + "\r\nContent-Disposition: form-data; name=\"file\"; filename=\"" + filename2 + "\"\r\nContent-Type: " + mime + "\r\n\r\n";
                        String categoryPart = categoryId > 0 ? "--" + boundary + "\r\nContent-Disposition: form-data; name=\"category_id\"\r\n\r\n" + categoryId + "\r\n" : "";
                        String tail = "\r\n" + categoryPart + "--" + boundary + "--\r\n";
                        ByteArrayOutputStream body = new ByteArrayOutputStream();
                        body.write(head.getBytes(StandardCharsets.UTF_8));
                        body.write(fileBytes);
                        body.write(tail.getBytes(StandardCharsets.UTF_8));
                        byte[] payload = body.toByteArray();
                        URL url = new URL(this.session.getServerUrl() + "/wp-json/wartaradar/v1/media");
                        conn = (HttpURLConnection) url.openConnection();
                        conn.setRequestMethod("POST");
                        conn.setConnectTimeout(20000);
                        conn.setReadTimeout(UPLOAD_TIMEOUT_MS);
                        conn.setDoOutput(true);
                        conn.setRequestProperty("Accept", "application/json");
                        String token = this.session.getToken();
                        if (!TextUtils.isEmpty(token)) {
                            conn.setRequestProperty("Authorization", "Bearer " + token);
                            conn.setRequestProperty("X-WartaRadar-Token", token);
                        }
                        conn.setRequestProperty("Content-Type", "multipart/form-data; boundary=" + boundary);
                        conn.setFixedLengthStreamingMode(payload.length);
                        OutputStream os = conn.getOutputStream();
                        try {
                            os.write(payload);
                            os.flush();
                            if (os != null) {
                                os.close();
                            }
                            int code = conn.getResponseCode();
                            final JSONObject res = readJsonResponse(conn, code);
                            this.main.post(new Runnable() { // from class: com.wartaradar.media.ApiClient$$ExternalSyntheticLambda1
                                @Override // java.lang.Runnable
                                public final void run() {
                                    cb.onSuccess(res);
                                }
                            });
                            if (conn == null) {
                                return;
                            }
                            conn.disconnect();
                        } catch (Throwable th) {
                            if (os == null) {
                                throw th;
                            }
                            try {
                                os.close();
                                throw th;
                            } catch (Throwable th2) {
                                th.addSuppressed(th2);
                                throw th;
                            }
                        }
                    } catch (Throwable th3) {
                        if (is == null) {
                            throw th3;
                        }
                        try {
                            is.close();
                            throw th3;
                        } catch (Throwable th4) {
                            th3.addSuppressed(th4);
                            throw th3;
                        }
                    }
                } catch (Exception e) {
                    this.main.post(new Runnable() { // from class: com.wartaradar.media.ApiClient$$ExternalSyntheticLambda3
                        @Override // java.lang.Runnable
                        public final void run() {
                            cb.onError("Gagal mengunggah gambar: " + e.getMessage(), 0);
                        }
                    });
                    if (0 == 0) {
                    }
                }
        } catch (Throwable th5) {
            if (0 != 0) {
                conn.disconnect();
            }
            throw th5;
        }
    }

    private String queryDisplayName(Uri uri) {
        int idx;
        Cursor cursor = null;
        try {
            cursor = this.appContext.getContentResolver().query(uri, new String[]{"_display_name"}, null, null, null);
            if (cursor != null && cursor.moveToFirst() && (idx = cursor.getColumnIndex("_display_name")) >= 0) {
                return cursor.getString(idx);
            }
            if (cursor == null) {
                return null;
            }
        } catch (Exception e) {
            if (cursor == null) {
                return null;
            }
        } finally {
            if (cursor != null) {
                cursor.close();
            }
        }
        return null;
    }
}
