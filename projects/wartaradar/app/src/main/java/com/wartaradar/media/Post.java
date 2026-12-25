package com.wartaradar.media;

import org.json.JSONArray;
import org.json.JSONObject;

/* JADX INFO: loaded from: classes2.dex */
public class Post {
    public int featuredMedia;
    public int id;
    public String title = "";
    public String excerpt = "";
    public String status = "";
    public String statusLabel = "";
    public String dateLabel = "";
    public String link = "";
    public String authorName = "";
    public String thumbnail = "";
    public String categoryNames = "";
    public boolean canDelete = false;

    public static Post fromJson(JSONObject o) {
        Post p = new Post();
        if (o == null) {
            return p;
        }
        p.id = o.optInt("id", 0);
        p.title = o.optString("title", "");
        p.excerpt = o.optString("excerpt", "");
        p.status = o.optString("status", "draft");
        p.statusLabel = o.optString("status_label", p.status);
        p.dateLabel = o.optString("date_label", "");
        p.link = o.optString("link", "");
        p.authorName = o.optString("author_name", "");
        p.thumbnail = o.optString("thumbnail", "");
        p.featuredMedia = o.optInt("featured_media", 0);
        p.canDelete = o.optBoolean("can_delete", false);
        JSONArray cats = o.optJSONArray("categories");
        if (cats != null) {
            StringBuilder sb = new StringBuilder();
            for (int i = 0; i < cats.length(); i++) {
                JSONObject c = cats.optJSONObject(i);
                if (c != null) {
                    String name = c.optString("name", "");
                    if (!name.isEmpty()) {
                        if (sb.length() > 0) {
                            sb.append(", ");
                        }
                        sb.append(name);
                    }
                }
            }
            p.categoryNames = sb.toString();
        }
        return p;
    }
}
