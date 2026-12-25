package com.wartaradar.media;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.DialogInterface;
import android.content.Intent;
import android.graphics.drawable.Drawable;
import android.graphics.drawable.GradientDrawable;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.text.Editable;
import android.text.TextUtils;
import android.text.TextWatcher;
import android.view.View;
import android.view.ViewGroup;
import android.widget.AbsListView;
import android.widget.AdapterView;
import android.widget.BaseAdapter;
import android.widget.Button;
import android.widget.CheckBox;
import android.widget.EditText;
import android.widget.ImageButton;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ListAdapter;
import android.widget.ListView;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;
import java.util.ArrayList;
import java.util.Iterator;
import java.util.List;
import org.json.JSONArray;
import org.json.JSONObject;

/* JADX INFO: loaded from: classes2.dex */
public class MainActivity extends Activity {
    private static final int REQ_EDITOR = 2001;
    private PostAdapter adapter;
    private ApiClient api;
    private ImageButton btnLogout;
    private ImageButton btnMenu;
    private Button btnNew;
    private ImageButton btnProfile;
    private View drawerPodcast;
    private View drawerScrim;
    private EditText etSearch;
    private LinearLayout filterContainer;
    private ListView lvPosts;
    private View podcastDrawer;
    private ProgressBar progressList;
    private SessionManager session;
    private TextView tvCount;
    private TextView tvEmpty;
    private TextView tvRefresh;
    private TextView tvUser;
    private final List<CheckBox> filterChips = new ArrayList();
    private final List<Post> posts = new ArrayList();
    private String selectedStatus = "";
    private String currentSearch = "";
    private int page = 1;
    private int totalPages = 1;
    private boolean loading = false;
    private final Handler handler = new Handler(Looper.getMainLooper());
    private final Runnable searchRunnable = new Runnable() { // from class: com.wartaradar.media.MainActivity$$ExternalSyntheticLambda10
        @Override // java.lang.Runnable
        public final void run() {
            MainActivity.this.lambda$new$0();
        }
    };

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$new$0() {
        loadPosts(true);
    }

    @Override // android.app.Activity
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        this.session = new SessionManager(this);
        if (!this.session.isLoggedIn()) {
            openLogin();
            return;
        }
        this.api = new ApiClient(this, this.session);
        setContentView(R.layout.activity_main);
        this.lvPosts = (ListView) findViewById(R.id.lvPosts);
        this.tvEmpty = (TextView) findViewById(R.id.tvEmpty);
        this.tvCount = (TextView) findViewById(R.id.tvCount);
        this.tvUser = (TextView) findViewById(R.id.tvUser);
        this.tvRefresh = (TextView) findViewById(R.id.tvRefresh);
        this.etSearch = (EditText) findViewById(R.id.etSearch);
        this.progressList = (ProgressBar) findViewById(R.id.progressList);
        this.filterContainer = (LinearLayout) findViewById(R.id.filterContainer);
        this.btnLogout = (ImageButton) findViewById(R.id.btnLogout);
        this.btnProfile = (ImageButton) findViewById(R.id.btnProfile);
        this.btnNew = (Button) findViewById(R.id.btnNew);
        this.btnMenu = (ImageButton) findViewById(R.id.btnMenu);
        this.drawerScrim = findViewById(R.id.drawerScrim);
        this.podcastDrawer = findViewById(R.id.podcastDrawer);
        this.drawerPodcast = findViewById(R.id.drawerPodcast);
        this.tvUser.setText("Halo, " + this.session.displayName() + " • " + this.session.roleLabel());
        buildFilters();
        this.adapter = new PostAdapter();
        this.lvPosts.setAdapter((ListAdapter) this.adapter);
        this.lvPosts.setOnItemClickListener(new AdapterView.OnItemClickListener() { // from class: com.wartaradar.media.MainActivity$$ExternalSyntheticLambda0
            @Override // android.widget.AdapterView.OnItemClickListener
            public final void onItemClick(AdapterView adapterView, View view, int i, long j) {
                MainActivity.this.lambda$onCreate$1(adapterView, view, i, j);
            }
        });
        this.lvPosts.setOnScrollListener(new AbsListView.OnScrollListener() { // from class: com.wartaradar.media.MainActivity.1
            @Override // android.widget.AbsListView.OnScrollListener
            public void onScrollStateChanged(AbsListView view, int scrollState) {
            }

            @Override // android.widget.AbsListView.OnScrollListener
            public void onScroll(AbsListView view, int firstVisibleItem, int visibleItemCount, int totalItemCount) {
                if (!MainActivity.this.loading && MainActivity.this.page <= MainActivity.this.totalPages && totalItemCount > 0 && firstVisibleItem + visibleItemCount >= totalItemCount - 2) {
                    MainActivity.this.loadPosts(false);
                }
            }
        });
        this.etSearch.addTextChangedListener(new TextWatcher() { // from class: com.wartaradar.media.MainActivity.2
            @Override // android.text.TextWatcher
            public void beforeTextChanged(CharSequence s, int start, int count, int after) {
            }

            @Override // android.text.TextWatcher
            public void onTextChanged(CharSequence s, int start, int before, int count) {
            }

            @Override // android.text.TextWatcher
            public void afterTextChanged(Editable s) {
                MainActivity.this.handler.removeCallbacks(MainActivity.this.searchRunnable);
                MainActivity.this.currentSearch = s.toString().trim();
                MainActivity.this.handler.postDelayed(MainActivity.this.searchRunnable, 450L);
            }
        });
        this.tvRefresh.setOnClickListener(new View.OnClickListener() { // from class: com.wartaradar.media.MainActivity$$ExternalSyntheticLambda2
            @Override // android.view.View.OnClickListener
            public final void onClick(View view) {
                MainActivity.this.lambda$onCreate$2(view);
            }
        });
        this.btnNew.setOnClickListener(new View.OnClickListener() { // from class: com.wartaradar.media.MainActivity$$ExternalSyntheticLambda3
            @Override // android.view.View.OnClickListener
            public final void onClick(View view) {
                MainActivity.this.lambda$onCreate$3(view);
            }
        });
        this.btnLogout.setOnClickListener(new View.OnClickListener() { // from class: com.wartaradar.media.MainActivity$$ExternalSyntheticLambda4
            @Override // android.view.View.OnClickListener
            public final void onClick(View view) {
                MainActivity.this.lambda$onCreate$4(view);
            }
        });
        this.btnProfile.setOnClickListener(new View.OnClickListener() { // from class: com.wartaradar.media.MainActivity$$ExternalSyntheticLambda5
            @Override // android.view.View.OnClickListener
            public final void onClick(View view) {
                MainActivity.this.lambda$onCreate$5(view);
            }
        });
        if (this.session.canManagePodcast()) {
            this.btnMenu.setVisibility(0);
            this.btnMenu.setOnClickListener(new View.OnClickListener() { // from class: com.wartaradar.media.MainActivity$$ExternalSyntheticLambda6
                @Override // android.view.View.OnClickListener
                public final void onClick(View view) {
                    MainActivity.this.lambda$onCreate$6(view);
                }
            });
            this.drawerScrim.setOnClickListener(new View.OnClickListener() { // from class: com.wartaradar.media.MainActivity$$ExternalSyntheticLambda7
                @Override // android.view.View.OnClickListener
                public final void onClick(View view) {
                    MainActivity.this.lambda$onCreate$7(view);
                }
            });
            this.drawerPodcast.setOnClickListener(new View.OnClickListener() { // from class: com.wartaradar.media.MainActivity$$ExternalSyntheticLambda8
                @Override // android.view.View.OnClickListener
                public final void onClick(View view) {
                    MainActivity.this.lambda$onCreate$8(view);
                }
            });
        }
        loadPosts(true);
        UpdateManager.check(this, this.api);
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$onCreate$1(AdapterView parent, View view, int position, long id) {
        if (position >= 0 && position < this.posts.size()) {
            Post p = this.posts.get(position);
            Intent intent = new Intent(this, (Class<?>) EditorActivity.class);
            intent.putExtra(EditorActivity.EXTRA_POST_ID, p.id);
            startActivityForResult(intent, REQ_EDITOR);
        }
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$onCreate$2(View v) {
        loadPosts(true);
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$onCreate$3(View v) {
        Intent intent = new Intent(this, (Class<?>) EditorActivity.class);
        startActivityForResult(intent, REQ_EDITOR);
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$onCreate$4(View v) {
        confirmLogout();
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$onCreate$5(View v) {
        startActivity(new Intent(this, (Class<?>) ProfileActivity.class));
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$onCreate$6(View v) {
        togglePodcastDrawer();
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$onCreate$7(View v) {
        closePodcastDrawer();
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$onCreate$8(View v) {
        closePodcastDrawer();
        startActivity(new Intent(this, (Class<?>) PodcastActivity.class));
    }

    private void togglePodcastDrawer() {
        boolean open = this.podcastDrawer.getVisibility() == 0;
        if (open) {
            closePodcastDrawer();
        } else {
            this.podcastDrawer.setVisibility(0);
            this.drawerScrim.setVisibility(0);
        }
    }

    private void closePodcastDrawer() {
        this.podcastDrawer.setVisibility(8);
        this.drawerScrim.setVisibility(8);
    }

    @Override // android.app.Activity
    public void onBackPressed() {
        if (this.podcastDrawer != null && this.podcastDrawer.getVisibility() == 0) {
            closePodcastDrawer();
        } else {
            super.onBackPressed();
        }
    }

    private void buildFilters() {
        String[][] filters = {new String[]{"Semua", ""}, new String[]{"Terbit", "publish"}, new String[]{"Draft", "draft"}, new String[]{"Review", "pending"}};
        for (int i = 0; i < filters.length; i++) {
            CheckBox cb = new CheckBox(this);
            cb.setText(filters[i][0]);
            cb.setTag(filters[i][1]);
            cb.setButtonDrawable((Drawable) null);
            cb.setBackgroundResource(R.drawable.bg_chip);
            cb.setTextColor(getColorStateList(R.color.chip_text));
            cb.setTextSize(13.0f);
            cb.setGravity(17);
            cb.setSingleLine(true);
            cb.setMinWidth(0);
            cb.setMinHeight(0);
            int ph = dp(16);
            cb.setPadding(ph, 0, ph, 0);
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-2, dp(36));
            lp.setMargins(0, 0, dp(8), 0);
            cb.setLayoutParams(lp);
            if (i == 0) {
                cb.setChecked(true);
            }
            cb.setOnClickListener(new View.OnClickListener() { // from class: com.wartaradar.media.MainActivity$$ExternalSyntheticLambda9
                @Override // android.view.View.OnClickListener
                public final void onClick(View view) {
                    MainActivity.this.lambda$buildFilters$9(view);
                }
            });
            this.filterChips.add(cb);
            this.filterContainer.addView(cb);
        }
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$buildFilters$9(View v) {
        Iterator<CheckBox> it = this.filterChips.iterator();
        while (true) {
            boolean z = true;
            if (!it.hasNext()) {
                break;
            }
            CheckBox c = it.next();
            if (c != v) {
                z = false;
            }
            c.setChecked(z);
        }
        Object tag = v.getTag();
        this.selectedStatus = tag != null ? tag.toString() : "";
        loadPosts(true);
    }

    /* JADX INFO: Access modifiers changed from: private */
    public void loadPosts(final boolean reset) {
        if (this.loading && !reset) {
            return;
        }
        boolean showSpinner = true;
        if (reset) {
            this.page = 1;
            this.totalPages = 1;
        }
        this.loading = true;
        final int requestedPage = this.page;
        if (!reset || !this.posts.isEmpty()) {
            showSpinner = false;
        }
        if (showSpinner) {
            this.progressList.setVisibility(0);
            this.tvEmpty.setVisibility(8);
        }
        if (reset && !this.posts.isEmpty()) {
            this.tvCount.setText("Memuat ulang…");
        } else if (!reset) {
            this.tvCount.setText("Memuat berita berikutnya…");
        }
        this.api.listPosts(requestedPage, this.currentSearch, this.selectedStatus, new ApiClient.JsonCallback() { // from class: com.wartaradar.media.MainActivity.3
            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onSuccess(JSONObject data) {
                String str;
                MainActivity.this.loading = false;
                MainActivity.this.progressList.setVisibility(8);
                if (reset) {
                    MainActivity.this.posts.clear();
                }
                JSONArray arr = data.optJSONArray("items");
                if (arr != null) {
                    for (int i = 0; i < arr.length(); i++) {
                        JSONObject o = arr.optJSONObject(i);
                        if (o != null) {
                            MainActivity.this.posts.add(Post.fromJson(o));
                        }
                    }
                }
                MainActivity.this.totalPages = Math.max(1, data.optInt("pages", 1));
                MainActivity.this.page = data.optInt("page", requestedPage) + 1;
                int total = data.optInt("total", MainActivity.this.posts.size());
                MainActivity.this.adapter.notifyDataSetChanged();
                MainActivity.this.updateHeaderCount(total);
                if (MainActivity.this.posts.isEmpty()) {
                    TextView textView = MainActivity.this.tvEmpty;
                    if (TextUtils.isEmpty(MainActivity.this.currentSearch)) {
                        str = "Belum ada berita.\nTekan tombol Tulis Berita untuk membuat artikel pertama.";
                    } else {
                        str = "Tidak ada berita yang cocok dengan pencarian.";
                    }
                    textView.setText(str);
                    MainActivity.this.tvEmpty.setVisibility(0);
                    return;
                }
                MainActivity.this.tvEmpty.setVisibility(8);
            }

            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onError(String message, int httpCode) {
                MainActivity.this.loading = false;
                MainActivity.this.progressList.setVisibility(8);
                if (httpCode == 401) {
                    MainActivity.this.sessionExpired();
                    return;
                }
                if (MainActivity.this.posts.isEmpty()) {
                    MainActivity.this.tvEmpty.setText("Gagal memuat berita.\n" + message + "\n\nTekan \"Muat ulang\" untuk mencoba lagi.");
                    MainActivity.this.tvEmpty.setVisibility(0);
                    MainActivity.this.tvCount.setText("Gagal memuat");
                } else {
                    Toast.makeText(MainActivity.this, message, 1).show();
                    MainActivity.this.updateHeaderCount(MainActivity.this.posts.size());
                }
            }
        });
    }

    /* JADX INFO: Access modifiers changed from: private */
    public void updateHeaderCount(int total) {
        String statusLabel;
        if (this.selectedStatus.isEmpty()) {
            statusLabel = "semua status";
        } else if ("publish".equals(this.selectedStatus)) {
            statusLabel = "terbit";
        } else if ("pending".equals(this.selectedStatus)) {
            statusLabel = "menunggu review";
        } else {
            statusLabel = this.selectedStatus;
        }
        String q = TextUtils.isEmpty(this.currentSearch) ? "" : " • \"" + this.currentSearch + "\"";
        this.tvCount.setText(total + " berita • " + statusLabel + q);
    }

    private void confirmLogout() {
        new AlertDialog.Builder(this).setTitle("Keluar").setMessage("Keluar dari akun " + this.session.displayName() + "?").setPositiveButton("Keluar", new DialogInterface.OnClickListener() { // from class: com.wartaradar.media.MainActivity$$ExternalSyntheticLambda1
            @Override // android.content.DialogInterface.OnClickListener
            public final void onClick(DialogInterface dialogInterface, int i) {
                MainActivity.this.lambda$confirmLogout$10(dialogInterface, i);
            }
        }).setNegativeButton("Batal", (DialogInterface.OnClickListener) null).show();
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$confirmLogout$10(DialogInterface d, int w) {
        doLogout();
    }

    private void doLogout() {
        String token = this.session.getToken();
        this.session.clear();
        this.api.logout(token, new ApiClient.JsonCallback() { // from class: com.wartaradar.media.MainActivity.4
            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onSuccess(JSONObject data) {
            }

            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onError(String message, int httpCode) {
            }
        });
        openLogin();
    }

    /* JADX INFO: Access modifiers changed from: private */
    public void openPreview(Post p) {
        Intent intent = new Intent(this, (Class<?>) PostPreviewActivity.class);
        intent.putExtra(PostPreviewActivity.EXTRA_POST_ID, p.id);
        startActivity(intent);
    }

    /* JADX INFO: Access modifiers changed from: private */
    public void confirmDelete(final Post p) {
        new AlertDialog.Builder(this).setTitle("Hapus Artikel").setMessage("Yakin ingin menghapus artikel \"" + p.title + "\"? Tindakan ini tidak dapat dibatalkan.").setPositiveButton("Hapus", new DialogInterface.OnClickListener() {
            @Override // android.content.DialogInterface.OnClickListener
            public void onClick(DialogInterface dialogInterface, int i) {
                MainActivity.this.doDelete(p);
            }
        }).setNegativeButton("Batal", (DialogInterface.OnClickListener) null).show();
    }

    /* JADX INFO: Access modifiers changed from: private */
    public void doDelete(final Post p) {
        Toast.makeText(this, "Menghapus artikel…", 0).show();
        this.api.deletePost(p.id, new ApiClient.JsonCallback() {
            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onSuccess(JSONObject data) {
                for (int i = MainActivity.this.posts.size() - 1; i >= 0; i--) {
                    if (MainActivity.this.posts.get(i).id == p.id) {
                        MainActivity.this.posts.remove(i);
                        break;
                    }
                }
                MainActivity.this.adapter.notifyDataSetChanged();
                MainActivity.this.updateHeaderCount(MainActivity.this.posts.size());
                if (MainActivity.this.posts.isEmpty()) {
                    MainActivity.this.tvEmpty.setText("Belum ada berita.\nTekan tombol Tulis Berita untuk membuat artikel pertama.");
                    MainActivity.this.tvEmpty.setVisibility(0);
                }
                Toast.makeText(MainActivity.this, "Artikel dihapus.", 0).show();
            }

            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onError(String message, int httpCode) {
                if (httpCode == 401) {
                    MainActivity.this.sessionExpired();
                    return;
                }
                Toast.makeText(MainActivity.this, "Gagal menghapus: " + message, 1).show();
            }
        });
    }

    /* JADX INFO: Access modifiers changed from: private */
    public void sessionExpired() {
        Toast.makeText(this, "Sesi berakhir. Silakan masuk kembali.", 1).show();
        this.session.clear();
        openLogin();
    }

    private void openLogin() {
        Intent intent = new Intent(this, (Class<?>) LoginActivity.class);
        intent.addFlags(268468224);
        startActivity(intent);
        finish();
    }

    @Override // android.app.Activity
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (requestCode == REQ_EDITOR && resultCode == -1) {
            loadPosts(true);
        }
    }

    @Override // android.app.Activity
    protected void onDestroy() {
        this.handler.removeCallbacks(this.searchRunnable);
        super.onDestroy();
    }

    /* JADX INFO: Access modifiers changed from: private */
    public int dp(int value) {
        return (int) ((getResources().getDisplayMetrics().density * value) + 0.5f);
    }

    private class PostAdapter extends BaseAdapter {
        private PostAdapter() {
        }

        @Override // android.widget.Adapter
        public int getCount() {
            return MainActivity.this.posts.size();
        }

        @Override // android.widget.Adapter
        public Object getItem(int position) {
            return MainActivity.this.posts.get(position);
        }

        @Override // android.widget.Adapter
        public long getItemId(int position) {
            return ((Post) MainActivity.this.posts.get(position)).id;
        }

        @Override // android.widget.Adapter
        public View getView(int position, View convertView, ViewGroup parent) {
            ViewHolder h;
            if (convertView == null) {
                convertView = MainActivity.this.getLayoutInflater().inflate(R.layout.item_post, parent, false);
                h = new ViewHolder(convertView);
                convertView.setTag(h);
            } else {
                h = (ViewHolder) convertView.getTag();
            }
            Post p = (Post) MainActivity.this.posts.get(position);
            h.tvTitle.setText(p.title);
            if (!TextUtils.isEmpty(p.excerpt)) {
                h.tvExcerpt.setVisibility(0);
                h.tvExcerpt.setText(p.excerpt);
            } else {
                h.tvExcerpt.setVisibility(8);
            }
            styleBadge(h.tvBadge, p.status);
            StringBuilder meta = new StringBuilder();
            if (!TextUtils.isEmpty(p.categoryNames)) {
                meta.append(p.categoryNames).append(" • ");
            }
            if (!TextUtils.isEmpty(p.dateLabel)) {
                meta.append(p.dateLabel);
            }
            if (!TextUtils.isEmpty(p.authorName)) {
                meta.append(" • ").append(p.authorName);
            }
            h.tvMeta.setText(meta.toString());
            if (!TextUtils.isEmpty(p.thumbnail)) {
                h.ivThumbPlaceholder.setVisibility(8);
                ImageLoader.load(p.thumbnail, h.ivThumb);
            } else {
                h.ivThumb.setTag(null);
                h.ivThumb.setImageDrawable(null);
                h.ivThumbPlaceholder.setVisibility(0);
            }
            h.btnView.setOnClickListener(new View.OnClickListener() {
                @Override
                public void onClick(View v) {
                    MainActivity.this.openPreview(p);
                }
            });
            h.btnEdit.setOnClickListener(new View.OnClickListener() {
                @Override
                public void onClick(View v) {
                    // Cek role sebelum buka editor
                    if (MainActivity.this.session.canEditPost(p)) {
                        Intent intent = new Intent(MainActivity.this, (Class<?>) EditorActivity.class);
                        intent.putExtra(EditorActivity.EXTRA_POST_ID, p.id);
                        MainActivity.this.startActivityForResult(intent, REQ_EDITOR);
                    }
                }
            });
            if (p.canDelete) {
                h.btnDelete.setVisibility(0);
                h.btnDelete.setOnClickListener(new View.OnClickListener() {
                    @Override
                    public void onClick(View v) {
                        MainActivity.this.confirmDelete(p);
                    }
                });
            } else {
                h.btnDelete.setVisibility(8);
            }
            return convertView;
        }

        private void styleBadge(TextView badge, String status) {
            int bg;
            int fg;
            String label;
            if ("publish".equals(status)) {
                bg = MainActivity.this.getColor(R.color.wr_success_bg);
                fg = MainActivity.this.getColor(R.color.wr_success);
                label = "TERBIT";
            } else if ("pending".equals(status)) {
                bg = MainActivity.this.getColor(R.color.wr_warn_bg);
                fg = MainActivity.this.getColor(R.color.wr_warn);
                label = "REVIEW";
            } else if ("future".equals(status)) {
                bg = MainActivity.this.getColor(R.color.wr_blue_light);
                fg = MainActivity.this.getColor(R.color.wr_blue);
                label = "TERJADWAL";
            } else if ("private".equals(status)) {
                bg = MainActivity.this.getColor(R.color.wr_danger_bg);
                fg = MainActivity.this.getColor(R.color.wr_danger);
                label = "PRIVAT";
            } else {
                bg = -1117449;
                fg = MainActivity.this.getColor(R.color.wr_muted);
                label = "DRAFT";
            }
            GradientDrawable gd = new GradientDrawable();
            gd.setCornerRadius(MainActivity.this.dp(6));
            gd.setColor(bg);
            badge.setBackground(gd);
            badge.setTextColor(fg);
            badge.setText(label);
        }

        private class ViewHolder {
            final ImageView ivThumb;
            final ImageView ivThumbPlaceholder;
            final TextView tvBadge;
            final TextView tvExcerpt;
            final TextView tvMeta;
            final TextView tvTitle;
            final TextView btnView;
            final TextView btnEdit;
            final TextView btnDelete;

            ViewHolder(View v) {
                this.tvTitle = (TextView) v.findViewById(R.id.tvTitle);
                this.tvExcerpt = (TextView) v.findViewById(R.id.tvExcerpt);
                this.tvBadge = (TextView) v.findViewById(R.id.tvBadge);
                this.tvMeta = (TextView) v.findViewById(R.id.tvMeta);
                this.ivThumb = (ImageView) v.findViewById(R.id.ivThumb);
                this.ivThumbPlaceholder = (ImageView) v.findViewById(R.id.ivThumbPlaceholder);
                this.btnView = (TextView) v.findViewById(R.id.btnView);
                this.btnEdit = (TextView) v.findViewById(R.id.btnEdit);
                this.btnDelete = (TextView) v.findViewById(R.id.btnDelete);
            }
        }
    }
}
