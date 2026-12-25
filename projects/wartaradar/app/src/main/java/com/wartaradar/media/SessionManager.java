package com.wartaradar.media;

import android.content.Context;
import android.content.SharedPreferences;
import android.text.TextUtils;
import org.json.JSONObject;

/* JADX INFO: loaded from: classes2.dex */
public class SessionManager {
    private static final String DEFAULT_SERVER = "https://wartaradar.com";
    private static final String KEY_SERVER = "server_url";
    private static final String KEY_TOKEN = "token";
    private static final String KEY_USER = "user_json";
    private static final String PREFS = "wartaradar_session";
    private final SharedPreferences prefs;

    public SessionManager(Context context) {
        this.prefs = context.getApplicationContext().getSharedPreferences(PREFS, 0);
    }

    public boolean isLoggedIn() {
        return (TextUtils.isEmpty(getToken()) || getUser() == null) ? false : true;
    }

    public String getToken() {
        return this.prefs.getString(KEY_TOKEN, "");
    }

    public String getServerUrl() {
        String s = this.prefs.getString(KEY_SERVER, "");
        if (TextUtils.isEmpty(s)) {
            s = DEFAULT_SERVER;
        }
        return normalizeServer(s);
    }

    public void setServerUrl(String url) {
        this.prefs.edit().putString(KEY_SERVER, normalizeServer(url)).apply();
    }

    public static String normalizeServer(String url) {
        String s = url == null ? "" : url.trim();
        while (s.endsWith("/")) {
            s = s.substring(0, s.length() - 1);
        }
        if (TextUtils.isEmpty(s)) {
            return DEFAULT_SERVER;
        }
        if (!s.startsWith("http://") && !s.startsWith("https://")) {
            return "https://" + s;
        }
        return s;
    }

    public JSONObject getUser() {
        String raw = this.prefs.getString(KEY_USER, "");
        if (TextUtils.isEmpty(raw)) {
            return null;
        }
        try {
            return new JSONObject(raw);
        } catch (Exception e) {
            return null;
        }
    }

    public void saveLogin(String serverUrl, String token, JSONObject user) {
        this.prefs.edit().putString(KEY_SERVER, normalizeServer(serverUrl)).putString(KEY_TOKEN, token).putString(KEY_USER, user != null ? user.toString() : "").apply();
    }

    public void updateUser(JSONObject user) {
        if (user != null) {
            this.prefs.edit().putString(KEY_USER, user.toString()).apply();
        }
    }

    public void clear() {
        this.prefs.edit().remove(KEY_TOKEN).remove(KEY_USER).apply();
    }

    public boolean canPublish() {
        JSONObject u = getUser();
        return u != null && u.optBoolean("can_publish", false);
    }

    public boolean canEditPost(Post p) {
        // Admin: bisa edit semua
        if (isAdmin()) return true;
        // Editor/Redaksi/Jurnalis: hanya bisa edit post sendiri
        // Cek field authorName di post vs author_name di user login
        JSONObject u = getUser();
        if (u != null) {
            String authorLogin = u.optString("author_name", u.optString("author", ""));
            String usernameLogin = u.optString("username", "");
            // Bandingkan dengan authorName di post
            if (!authorLogin.isEmpty() && authorLogin.equals(p.authorName)) return true;
            // Fallback: cek username juga
            if (usernameLogin.equals(p.authorName)) return true;
        }
        return false;
    }

    public boolean canUpload() {
        JSONObject u = getUser();
        return u != null && u.optBoolean("can_upload", true);
    }

    public boolean canManagePodcast() {
        JSONObject u = getUser();
        return u != null && u.optBoolean("can_manage_podcast", false);
    }

    public boolean canPublishPodcast() {
        JSONObject u = getUser();
        return u != null && u.optBoolean("can_publish_podcast", false);
    }

    public boolean isAdmin() {
        JSONObject u = getUser();
        return u != null && "Admin".equals(u.optString("role_label", u.optString("role", "")));
    }

    public boolean isEditorOrRedaksi() {
        String role = roleLabel();
        return "Editor".equals(role) || "Redaksi".equals(role);
    }

    public boolean isJurnalis() {
        String role = roleLabel();
        return "Jurnalis".equals(role);
    }

    public String displayName() {
        JSONObject u = getUser();
        if (u == null) {
            return "";
        }
        String name = u.optString("name", "");
        if (TextUtils.isEmpty(name)) {
            return u.optString("username", "");
        }
        return name;
    }

    public String roleLabel() {
        JSONObject u = getUser();
        return u != null ? u.optString("role_label", u.optString("role", "Redaksi")) : "";
    }
}
