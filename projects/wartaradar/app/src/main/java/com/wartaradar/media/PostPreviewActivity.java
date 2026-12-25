package com.wartaradar.media;

import android.app.Activity;
import android.content.Intent;
import android.graphics.drawable.GradientDrawable;
import android.os.Bundle;
import android.text.Html;
import android.text.TextUtils;
import android.view.View;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.widget.ImageButton;
import android.widget.ImageView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

/**
 * Pratinjau hasil artikel sebelum dikirim/diterbitkan.
 *
 * Mode 1 — dari daftar berita (EXTRA_POST_ID): memuat artikel draft/pending/publish
 *          lewat GET /posts/{id} (hanya konten milik sendiri atau post yang boleh dilihat).
 * Mode 2 — dari editor (EXTRA_LOCAL = true): menampilkan judul, ringkasan, konten,
 *          status, dan gambar utama yang sedang diketik, tanpa menyimpan ke server.
 */
public class PostPreviewActivity extends Activity {

    public static final String EXTRA_POST_ID = "post_id";
    public static final String EXTRA_LOCAL = "local";
    public static final String EXTRA_TITLE = "title";
    public static final String EXTRA_EXCERPT = "excerpt";
    public static final String EXTRA_CONTENT = "content";
    public static final String EXTRA_STATUS = "status";
    public static final String EXTRA_THUMB = "thumb";

    private SessionManager session;
    private ApiClient api;
    private TextView badge;
    private ImageView hero;
    private WebView web;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        session = new SessionManager(this);
        if (!session.isLoggedIn()) {
            openLogin();
            return;
        }
        api = new ApiClient(this, session);
        setContentView(R.layout.activity_post_preview);

        ImageButton back = findViewById(R.id.previewBack);
        badge = findViewById(R.id.previewBadge);
        hero = findViewById(R.id.previewHero);
        web = findViewById(R.id.previewWeb);
        back.setOnClickListener(v -> finish());

        WebSettings settings = web.getSettings();
        settings.setJavaScriptEnabled(false);
        settings.setDomStorageEnabled(false);
        settings.setLoadsImagesAutomatically(true);

        boolean local = getIntent().getBooleanExtra(EXTRA_LOCAL, false);
        if (local) {
            String title = getIntent().getStringExtra(EXTRA_TITLE);
            String excerpt = getIntent().getStringExtra(EXTRA_EXCERPT);
            String content = getIntent().getStringExtra(EXTRA_CONTENT);
            String status = getIntent().getStringExtra(EXTRA_STATUS);
            String thumb = getIntent().getStringExtra(EXTRA_THUMB);
            render(title, excerpt, content, status, "Pratinjau dari editor", "", thumb, null);
        } else {
            int id = getIntent().getIntExtra(EXTRA_POST_ID, 0);
            if (id <= 0) {
                finish();
                return;
            }
            styleBadge("memuat");
            web.loadDataWithBaseURL(null,
                    "<html><body style='font-family:sans-serif'><p style='color:#6b7b8d;text-align:center;padding-top:48px'>Memuat artikel…</p></body></html>",
                    "text/html", "UTF-8", null);
            api.getPost(id, new ApiClient.JsonCallback() {
                @Override
                public void onSuccess(JSONObject data) {
                    render(
                            data.optString("title", ""),
                            data.optString("raw_excerpt", ""),
                            data.optString("content", ""),
                            data.optString("status", "draft"),
                            data.optString("date_label", ""),
                            data.optString("author_name", ""),
                            data.optString("thumbnail", ""),
                            data.optJSONArray("categories"));
                }

                @Override
                public void onError(String message, int code) {
                    badge.setVisibility(View.GONE);
                    web.loadDataWithBaseURL(null,
                            "<html><body style='font-family:sans-serif'><p style='color:#96281b;padding:24px'>"
                                    + Html.escapeHtml(message)
                                    + "</p></body></html>",
                            "text/html", "UTF-8", null);
                }
            });
        }
    }

    /**
     * Merender hasil pratinjau: badge status, gambar utama, kategori, judul, meta, ringkasan, dan isi.
     */
    private void render(String title, String excerpt, String content, String status,
                        String dateLabel, String author, String thumb, JSONArray categories) {
        styleBadge(status);

        if (!TextUtils.isEmpty(thumb)) {
            hero.setVisibility(View.VISIBLE);
            ImageLoader.load(thumb, hero);
        } else {
            hero.setVisibility(View.GONE);
        }

        String cat = "";
        if (categories != null && categories.length() > 0) {
            JSONObject c0 = categories.optJSONObject(0);
            if (c0 != null) {
                cat = Html.escapeHtml(c0.optString("name", ""));
            }
        }

        String safeTitle = Html.escapeHtml(title);
        String safeExcerpt = Html.escapeHtml(excerpt);
        StringBuilder meta = new StringBuilder();
        if (!TextUtils.isEmpty(cat)) {
            meta.append(Html.escapeHtml(cat)).append(" &nbsp;•&nbsp; ");
        }
        if (!TextUtils.isEmpty(dateLabel)) {
            meta.append(Html.escapeHtml(dateLabel));
        }
        if (!TextUtils.isEmpty(author)) {
            if (meta.length() > 0) {
                meta.append(" &nbsp;•&nbsp; ");
            }
            meta.append("Oleh ").append(Html.escapeHtml(author));
        }

        String cover = TextUtils.isEmpty(thumb) ? "" :
                "<img class='cover' src='" + Html.escapeHtml(thumb) + "' alt='Gambar utama'>";
        String excerptHtml = TextUtils.isEmpty(excerpt) ? "" :
                "<div class='excerpt'>" + safeExcerpt + "</div>";

        String html = "<!doctype html><html><head><meta name='viewport' content='width=device-width,initial-scale=1'>"
                + "<style>"
                + "*{box-sizing:border-box}body{font-family:sans-serif;color:#14273d;background:#fff;margin:0;line-height:1.75}"
                + ".book{max-width:760px;margin:0 auto;padding:20px 20px 48px}"
                + ".category{display:inline-block;color:#075ac9;background:#e8f3ff;border-radius:20px;padding:5px 12px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.4px}"
                + "h1{font-size:27px;line-height:1.22;margin:14px 0 10px;color:#102a43}"
                + ".meta{color:#6b7b8d;font-size:13px;border-bottom:1px solid #e3eaf0;padding-bottom:16px;margin-bottom:16px}"
                + ".excerpt{font-size:16px;font-weight:600;color:#334e68;background:#f5f9fc;border-left:4px solid #075ac9;padding:12px 14px;border-radius:6px;margin:0 0 18px}"
                + ".cover{display:block;width:100%;height:auto;border-radius:10px;margin:0 0 20px}"
                + ".article{font-size:17px;color:#253b50}.article p{margin:0 0 18px}.article img,.article video{max-width:100%;height:auto;border-radius:8px}"
                + ".article blockquote{margin:20px 0;padding:12px 16px;border-left:4px solid #075ac9;background:#f3f7fb;color:#456}"
                + "a{color:#075ac9}</style></head><body><main class='book'>"
                + (TextUtils.isEmpty(cat) ? "" : "<div class='category'>" + cat + "</div>")
                + "<h1>" + safeTitle + "</h1>"
                + (meta.length() > 0 ? "<div class='meta'>" + meta + "</div>" : "")
                + cover + excerptHtml
                + "<div class='article'>" + (TextUtils.isEmpty(content) ? "<p style='color:#6b7b8d'>Belum ada isi.</p>" : content) + "</div>"
                + "</main></body></html>";

        web.loadDataWithBaseURL(null, html, "text/html", "UTF-8", null);
    }

    /**
     * Badge status: TERBIT / REVIEW / TERJADWAL / PRIVAT / DRAFT (sesuai gaya daftar berita).
     */
    private void styleBadge(String status) {
        int bg;
        int fg;
        String label;
        if ("publish".equals(status)) {
            bg = getColor(R.color.wr_success_bg);
            fg = getColor(R.color.wr_success);
            label = "TERBIT";
        } else if ("pending".equals(status)) {
            bg = getColor(R.color.wr_warn_bg);
            fg = getColor(R.color.wr_warn);
            label = "REVIEW";
        } else if ("future".equals(status)) {
            bg = getColor(R.color.wr_blue_light);
            fg = getColor(R.color.wr_blue);
            label = "TERJADWAL";
        } else if ("private".equals(status)) {
            bg = getColor(R.color.wr_danger_bg);
            fg = getColor(R.color.wr_danger);
            label = "PRIVAT";
        } else if ("memuat".equals(status)) {
            bg = 0xFFEEF2F7;
            fg = getColor(R.color.wr_muted);
            label = "MEMUAT";
        } else {
            bg = 0xFFEEF2F7;
            fg = getColor(R.color.wr_muted);
            label = "DRAFT";
        }
        GradientDrawable gd = new GradientDrawable();
        gd.setCornerRadius(dp(6));
        gd.setColor(bg);
        badge.setBackground(gd);
        badge.setTextColor(fg);
        badge.setText(label);
        badge.setVisibility(View.VISIBLE);
    }

    private int dp(int value) {
        return (int) (getResources().getDisplayMetrics().density * value + 0.5f);
    }

    private void openLogin() {
        Intent intent = new Intent(this, LoginActivity.class);
        intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK);
        startActivity(intent);
        finish();
    }
}
