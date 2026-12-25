package com.wartaradar.media;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.DialogInterface;
import android.content.Intent;
import android.graphics.drawable.Drawable;
import android.net.Uri;
import android.os.Bundle;
import android.text.Editable;
import android.text.TextUtils;
import android.text.TextWatcher;
import android.view.View;
import android.widget.Button;
import android.widget.CheckBox;
import android.widget.CompoundButton;
import android.widget.EditText;
import android.widget.GridLayout;
import android.widget.ImageButton;
import android.widget.ImageView;
import android.widget.RadioButton;
import android.widget.RadioGroup;
import android.widget.TextView;
import android.widget.Toast;
import java.util.ArrayList;
import java.util.HashSet;
import java.util.List;
import java.util.Set;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import org.json.JSONArray;
import org.json.JSONObject;

/* JADX INFO: loaded from: classes2.dex */
public class EditorActivity extends Activity {
    public static final String EXTRA_POST_ID = "post_id";
    private static final int REQ_PICK_FEATURED = 3001;
    private static final int REQ_PICK_INLINE = 3002;
    private ApiClient api;
    private ImageButton btnBack;
    private Button btnInsertImage;
    private Button btnPickFeatured;
    private Button btnRemoveFeatured;
    private Button btnClearText;
    private Button btnPreview;
    private Button btnSave;
    private EditText etContent;
    private EditText etExcerpt;
    private EditText etTitle;
    private GridLayout gridCategories;
    private ImageView ivFeatured;
    private ImageView ivFeaturedPlaceholder;
    private View progressOverlay;
    private RadioButton rbDraft;
    private RadioButton rbPending;
    private RadioButton rbPublish;
    private RadioGroup rgStatus;
    private SessionManager session;
    private TextView tvCategoryHint;
    private TextView tvEditorSubtitle;
    private TextView tvEditorTitle;
    private TextView tvImageStatus;
    private TextView tvProgress;
    private TextView tvPublishNote;
    private int postId = 0;
    private int featuredMediaId = 0;
    private boolean isEdit = false;
    private boolean dirty = false;
    private boolean suppressDirty = true;
    private boolean saving = false;
    private final Set<Integer> selectedCategoryIds = new HashSet();
    private final List<CheckBox> categoryChips = new ArrayList();
    private final ExecutorService imagePool = Executors.newSingleThreadExecutor();

    @Override // android.app.Activity
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        this.session = new SessionManager(this);
        if (!this.session.isLoggedIn()) {
            openLogin();
            return;
        }
        this.api = new ApiClient(this, this.session);
        setContentView(R.layout.activity_editor);
        this.postId = getIntent().getIntExtra(EXTRA_POST_ID, 0);
        this.isEdit = this.postId > 0;
        this.btnBack = (ImageButton) findViewById(R.id.btnBack);
        this.tvEditorTitle = (TextView) findViewById(R.id.tvEditorTitle);
        this.tvEditorSubtitle = (TextView) findViewById(R.id.tvEditorSubtitle);
        this.etTitle = (EditText) findViewById(R.id.etTitle);
        this.etExcerpt = (EditText) findViewById(R.id.etExcerpt);
        this.etContent = (EditText) findViewById(R.id.etContent);
        this.btnInsertImage = (Button) findViewById(R.id.btnInsertImage);
        this.gridCategories = (GridLayout) findViewById(R.id.gridCategories);
        this.tvCategoryHint = (TextView) findViewById(R.id.tvCategoryHint);
        this.ivFeatured = (ImageView) findViewById(R.id.ivFeatured);
        this.ivFeaturedPlaceholder = (ImageView) findViewById(R.id.ivFeaturedPlaceholder);
        this.btnPickFeatured = (Button) findViewById(R.id.btnPickFeatured);
        this.btnRemoveFeatured = (Button) findViewById(R.id.btnRemoveFeatured);
        this.tvImageStatus = (TextView) findViewById(R.id.tvImageStatus);
        this.rgStatus = (RadioGroup) findViewById(R.id.rgStatus);
        this.rbDraft = (RadioButton) findViewById(R.id.rbDraft);
        this.rbPending = (RadioButton) findViewById(R.id.rbPending);
        this.rbPublish = (RadioButton) findViewById(R.id.rbPublish);
        this.tvPublishNote = (TextView) findViewById(R.id.tvPublishNote);
        this.btnSave = (Button) findViewById(R.id.btnSave);
        this.btnPreview = (Button) findViewById(R.id.btnPreview);
        this.btnClearText = (Button) findViewById(R.id.btnClearText);
        this.progressOverlay = findViewById(R.id.progressOverlay);
        this.tvProgress = (TextView) findViewById(R.id.tvProgress);
        this.tvEditorTitle.setText(this.isEdit ? R.string.title_edit_post : R.string.title_new_post);
        this.tvEditorSubtitle.setText(this.isEdit ? "Memuat artikel…" : "Artikel baru");
        // Role-based publish handling
        if (this.session.isAdmin()) {
            // Admin: rbPublish aktif, catatan tidak tampil
            this.rbPublish.setEnabled(true);
            this.rbPublish.setAlpha(1.0f);
            this.tvPublishNote.setVisibility(8);
        } else if (this.session.isEditorOrRedaksi()) {
            // Editor/Redaksi: rbPublish bisa diaktifkan, tapi tampil catatan
            this.rbPublish.setEnabled(true);
            this.rbPublish.setAlpha(1.0f);
            this.tvPublishNote.setVisibility(0);
            this.tvPublishNote.setText("Editor bisa publish, tapi admin yang berwenang full");
        } else {
            // Jurnalis: rbPublish dinonaktifkan, draft-only
            this.rbPublish.setEnabled(false);
            this.rbPublish.setAlpha(0.4f);
            this.rbDraft.setChecked(true);
            this.tvPublishNote.setVisibility(0);
            this.tvPublishNote.setText("Hanya admin yang bisa publish");
        }
        TextWatcher watcher = new TextWatcher() { // from class: com.wartaradar.media.EditorActivity.1
            @Override // android.text.TextWatcher
            public void beforeTextChanged(CharSequence s, int start, int count, int after) {
            }

            @Override // android.text.TextWatcher
            public void onTextChanged(CharSequence s, int start, int before, int count) {
            }

            @Override // android.text.TextWatcher
            public void afterTextChanged(Editable s) {
                if (!EditorActivity.this.suppressDirty) {
                    EditorActivity.this.dirty = true;
                }
            }
        };
        this.etTitle.addTextChangedListener(watcher);
        this.etExcerpt.addTextChangedListener(watcher);
        this.etContent.addTextChangedListener(watcher);
        this.rgStatus.setOnCheckedChangeListener(new RadioGroup.OnCheckedChangeListener() { // from class: com.wartaradar.media.EditorActivity$$ExternalSyntheticLambda0
            @Override // android.widget.RadioGroup.OnCheckedChangeListener
            public final void onCheckedChanged(RadioGroup radioGroup, int i) {
                EditorActivity.this.lambda$onCreate$0(radioGroup, i);
            }
        });
        this.btnBack.setOnClickListener(new View.OnClickListener() { // from class: com.wartaradar.media.EditorActivity$$ExternalSyntheticLambda1
            @Override // android.view.View.OnClickListener
            public final void onClick(View view) {
                EditorActivity.this.lambda$onCreate$1(view);
            }
        });
        this.btnPickFeatured.setOnClickListener(new View.OnClickListener() { // from class: com.wartaradar.media.EditorActivity$$ExternalSyntheticLambda2
            @Override // android.view.View.OnClickListener
            public final void onClick(View view) {
                EditorActivity.this.lambda$onCreate$2(view);
            }
        });
        this.btnRemoveFeatured.setOnClickListener(new View.OnClickListener() { // from class: com.wartaradar.media.EditorActivity$$ExternalSyntheticLambda3
            @Override // android.view.View.OnClickListener
            public final void onClick(View view) {
                EditorActivity.this.lambda$onCreate$3(view);
            }
        });
        this.btnInsertImage.setOnClickListener(new View.OnClickListener() { // from class: com.wartaradar.media.EditorActivity$$ExternalSyntheticLambda4
            @Override // android.view.View.OnClickListener
            public final void onClick(View view) {
                EditorActivity.this.lambda$onCreate$4(view);
            }
        });
        this.btnSave.setOnClickListener(new View.OnClickListener() { // from class: com.wartaradar.media.EditorActivity$$ExternalSyntheticLambda5
            @Override // android.view.View.OnClickListener
            public final void onClick(View view) {
                EditorActivity.this.lambda$onCreate$5(view);
            }
        });
        this.btnPreview.setOnClickListener(new View.OnClickListener() {
            @Override // android.view.View.OnClickListener
            public void onClick(View v) {
                previewCurrent();
            }
        });
        this.btnClearText.setOnClickListener(new View.OnClickListener() {
            @Override // android.view.View.OnClickListener
            public void onClick(View v) {
                confirmClearText();
            }
        });
        if (this.isEdit) {
            this.btnSave.setEnabled(false);
        }
        loadCategories();
        if (this.isEdit) {
            loadPost();
        } else {
            this.suppressDirty = false;
        }
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$onCreate$0(RadioGroup group, int checkedId) {
        if (!this.suppressDirty) {
            this.dirty = true;
        }
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$onCreate$1(View v) {
        handleBack();
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$onCreate$2(View v) {
        pickImage(REQ_PICK_FEATURED);
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$onCreate$3(View v) {
        removeFeatured();
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$onCreate$4(View v) {
        pickImage(REQ_PICK_INLINE);
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$onCreate$5(View v) {
        save();
    }

    private void loadCategories() {
        this.tvCategoryHint.setVisibility(0);
        this.tvCategoryHint.setText("Memuat kategori…");
        this.api.getCategories(new ApiClient.JsonCallback() { // from class: com.wartaradar.media.EditorActivity.2
            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onSuccess(JSONObject data) {
                JSONArray arr = data.optJSONArray("items");
                List<JSONObject> cats = new ArrayList<>();
                if (arr != null) {
                    for (int i = 0; i < arr.length(); i++) {
                        JSONObject o = arr.optJSONObject(i);
                        if (o != null) {
                            cats.add(o);
                        }
                    }
                }
                EditorActivity.this.buildCategoryChips(cats);
            }

            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onError(String message, int httpCode) {
                if (httpCode == 401) {
                    EditorActivity.this.sessionExpired();
                } else {
                    EditorActivity.this.tvCategoryHint.setVisibility(0);
                    EditorActivity.this.tvCategoryHint.setText("Gagal memuat kategori: " + message);
                }
            }
        });
    }

    /* JADX INFO: Access modifiers changed from: private */
    public void buildCategoryChips(List<JSONObject> cats) {
        this.gridCategories.removeAllViews();
        this.categoryChips.clear();
        if (cats.isEmpty()) {
            this.tvCategoryHint.setVisibility(0);
            this.tvCategoryHint.setText("Belum ada kategori.");
            return;
        }
        this.tvCategoryHint.setVisibility(8);
        if (!this.isEdit && this.selectedCategoryIds.isEmpty()) {
            for (JSONObject category : cats) {
                if ("Foto".equalsIgnoreCase(category.optString("name", ""))) {
                    int fotoId = category.optInt("id", 0);
                    if (fotoId <= 0) {
                        break;
                    }
                    this.selectedCategoryIds.add(Integer.valueOf(fotoId));
                    break;
                }
            }
        }
        for (JSONObject c : cats) {
            final int id = c.optInt("id", 0);
            String name = c.optString("name", "");
            if (id > 0 && !TextUtils.isEmpty(name)) {
                CheckBox cb = new CheckBox(this);
                cb.setText(name);
                cb.setTag(Integer.valueOf(id));
                cb.setButtonDrawable((Drawable) null);
                cb.setBackgroundResource(R.drawable.bg_chip);
                cb.setTextColor(getColorStateList(R.color.chip_text));
                cb.setTextSize(13.0f);
                cb.setGravity(17);
                cb.setSingleLine(true);
                cb.setEllipsize(TextUtils.TruncateAt.END);
                cb.setChecked(this.selectedCategoryIds.contains(Integer.valueOf(id)));
                cb.setPadding(dp(8), 0, dp(8), 0);
                cb.setMinWidth(0);
                cb.setMinHeight(0);
                GridLayout.LayoutParams lp = new GridLayout.LayoutParams();
                lp.width = 0;
                lp.height = dp(38);
                lp.columnSpec = GridLayout.spec(Integer.MIN_VALUE, 1.0f);
                lp.setMargins(0, 0, dp(8), dp(8));
                cb.setLayoutParams(lp);
                cb.setOnCheckedChangeListener(new CompoundButton.OnCheckedChangeListener() { // from class: com.wartaradar.media.EditorActivity$$ExternalSyntheticLambda7
                    @Override // android.widget.CompoundButton.OnCheckedChangeListener
                    public final void onCheckedChanged(CompoundButton compoundButton, boolean z) {
                        EditorActivity.this.lambda$buildCategoryChips$6(id, compoundButton, z);
                    }
                });
                this.categoryChips.add(cb);
                this.gridCategories.addView(cb);
            }
        }
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$buildCategoryChips$6(int id, CompoundButton buttonView, boolean isChecked) {
        if (isChecked) {
            this.selectedCategoryIds.add(Integer.valueOf(id));
        } else {
            this.selectedCategoryIds.remove(Integer.valueOf(id));
        }
        if (!this.suppressDirty) {
            this.dirty = true;
        }
    }

    private void loadPost() {
        this.tvProgress.setText("Memuat artikel…");
        this.api.getPost(this.postId, new ApiClient.JsonCallback() { // from class: com.wartaradar.media.EditorActivity.3
            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onSuccess(JSONObject data) {
                EditorActivity.this.suppressDirty = true;
                EditorActivity.this.etTitle.setText(data.optString("raw_title", data.optString("title", "")));
                EditorActivity.this.etExcerpt.setText(data.optString("raw_excerpt", ""));
                EditorActivity.this.etContent.setText(data.optString("content", ""));
                String status = data.optString("status", "draft");
                if ("publish".equals(status) && EditorActivity.this.session.canPublish()) {
                    EditorActivity.this.rbPublish.setChecked(true);
                } else if ("pending".equals(status)) {
                    EditorActivity.this.rbPending.setChecked(true);
                } else {
                    EditorActivity.this.rbDraft.setChecked(true);
                }
                EditorActivity.this.selectedCategoryIds.clear();
                JSONArray catIds = data.optJSONArray("category_ids");
                if (catIds != null) {
                    for (int i = 0; i < catIds.length(); i++) {
                        EditorActivity.this.selectedCategoryIds.add(Integer.valueOf(catIds.optInt(i, 0)));
                    }
                }
                for (CheckBox cb : EditorActivity.this.categoryChips) {
                    Object tag = cb.getTag();
                    if ((tag instanceof Integer) && EditorActivity.this.selectedCategoryIds.contains((Integer) tag)) {
                        cb.setChecked(true);
                    } else {
                        cb.setChecked(false);
                    }
                }
                EditorActivity.this.featuredMediaId = data.optInt("featured_media", 0);
                String thumb = data.optString("thumbnail", "");
                if (EditorActivity.this.featuredMediaId > 0 && !TextUtils.isEmpty(thumb)) {
                    EditorActivity.this.showFeaturedUrl(thumb);
                } else {
                    EditorActivity.this.showNoFeatured();
                }
                EditorActivity.this.tvEditorSubtitle.setText("Terakhir diubah: " + data.optString("date_label", "-"));
                EditorActivity.this.suppressDirty = false;
                EditorActivity.this.dirty = false;
                EditorActivity.this.btnSave.setEnabled(true);
            }

            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onError(String message, int httpCode) {
                if (httpCode == 401) {
                    EditorActivity.this.sessionExpired();
                } else {
                    Toast.makeText(EditorActivity.this, "Gagal memuat artikel: " + message, 1).show();
                    EditorActivity.this.finish();
                }
            }
        });
    }

    /* JADX INFO: Access modifiers changed from: private */
    public void showFeaturedUrl(String url) {
        this.ivFeaturedPlaceholder.setVisibility(8);
        ImageLoader.load(url, this.ivFeatured);
        this.btnRemoveFeatured.setVisibility(0);
        this.tvImageStatus.setText("Gambar utama siap dipakai.");
    }

    /* JADX INFO: Access modifiers changed from: private */
    public void showNoFeatured() {
        this.featuredMediaId = 0;
        this.ivFeatured.setTag(null);
        this.ivFeatured.setImageDrawable(null);
        this.ivFeaturedPlaceholder.setVisibility(0);
        this.btnRemoveFeatured.setVisibility(8);
        this.tvImageStatus.setText("Belum ada gambar utama.");
    }

    private void removeFeatured() {
        showNoFeatured();
        this.dirty = true;
    }

    private void pickImage(int requestCode) {
        Intent intent = new Intent("android.intent.action.GET_CONTENT");
        intent.setType("image/*");
        intent.addCategory("android.intent.category.OPENABLE");
        try {
            startActivityForResult(Intent.createChooser(intent, "Pilih gambar"), requestCode);
        } catch (Exception e) {
            Toast.makeText(this, "Tidak ada aplikasi galeri untuk memilih gambar.", 1).show();
        }
    }

    @Override // android.app.Activity
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (resultCode != -1 || data == null || data.getData() == null) {
            return;
        }
        Uri uri = data.getData();
        if (requestCode == REQ_PICK_FEATURED) {
            uploadImage(uri, true);
        } else if (requestCode == REQ_PICK_INLINE) {
            uploadImage(uri, false);
        }
    }

    private void uploadImage(Uri uri, final boolean asFeatured) {
        setBusy(true, asFeatured ? "Mengunggah gambar utama…" : "Mengunggah gambar…");
        int categoryId = this.selectedCategoryIds.isEmpty() ? 0 : this.selectedCategoryIds.iterator().next().intValue();
        this.api.uploadMedia(uri, categoryId, new ApiClient.JsonCallback() { // from class: com.wartaradar.media.EditorActivity.4
            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onSuccess(JSONObject data) {
                EditorActivity.this.setBusy(false, null);
                int id = data.optInt("id", 0);
                String url = data.optString("url", "");
                if (id <= 0 || TextUtils.isEmpty(url)) {
                    Toast.makeText(EditorActivity.this, "Unggah gambar gagal: respons server tidak lengkap.", 1).show();
                    return;
                }
                if (asFeatured) {
                    EditorActivity.this.featuredMediaId = id;
                    EditorActivity.this.ivFeaturedPlaceholder.setVisibility(8);
                    ImageLoader.load(url, EditorActivity.this.ivFeatured);
                    EditorActivity.this.btnRemoveFeatured.setVisibility(0);
                    EditorActivity.this.tvImageStatus.setText("Gambar utama siap dipakai.");
                    EditorActivity.this.dirty = true;
                    Toast.makeText(EditorActivity.this, "Gambar utama berhasil diunggah.", 0).show();
                    return;
                }
                String snippet = "<p><img src=\"" + url + "\" alt=\"\" /></p>";
                int start = Math.max(0, EditorActivity.this.etContent.getSelectionStart());
                Editable text = EditorActivity.this.etContent.getText();
                if (start > text.length()) {
                    start = text.length();
                }
                String insert = snippet;
                if (start > 0 && text.charAt(start - 1) != '\n') {
                    insert = "\n" + snippet;
                }
                if (start < text.length() && text.charAt(start) != '\n') {
                    insert = insert + "\n";
                }
                text.insert(start, insert);
                EditorActivity.this.dirty = true;
                Toast.makeText(EditorActivity.this, "Gambar disisipkan ke konten.", 0).show();
            }

            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onError(String message, int httpCode) {
                EditorActivity.this.setBusy(false, null);
                if (httpCode == 401) {
                    EditorActivity.this.sessionExpired();
                } else {
                    Toast.makeText(EditorActivity.this, "Gagal mengunggah gambar: " + message, 1).show();
                }
            }
        });
    }

    private String selectedStatus() {
        int checked = this.rgStatus.getCheckedRadioButtonId();
        if (checked == R.id.rbPublish) {
            return this.session.canPublish() ? "publish" : "draft";
        }
        return checked == R.id.rbPending ? "pending" : "draft";
    }

    private void previewCurrent() {
        Intent intent = new Intent(this, (Class<?>) PostPreviewActivity.class);
        intent.putExtra(PostPreviewActivity.EXTRA_LOCAL, true);
        intent.putExtra(PostPreviewActivity.EXTRA_TITLE, this.etTitle.getText().toString().trim());
        intent.putExtra(PostPreviewActivity.EXTRA_EXCERPT, this.etExcerpt.getText().toString().trim());
        intent.putExtra(PostPreviewActivity.EXTRA_CONTENT, this.etContent.getText().toString());
        intent.putExtra(PostPreviewActivity.EXTRA_STATUS, selectedStatus());
        Object tag = this.ivFeatured.getTag();
        intent.putExtra(PostPreviewActivity.EXTRA_THUMB, tag instanceof String ? (String) tag : "");
        startActivity(intent);
    }

    private void confirmClearText() {
        new AlertDialog.Builder(this).setTitle("Bersihkan Teks").setMessage("Judul, ringkasan, dan isi artikel akan dikosongkan. Perubahan tetap harus Anda simpan agar diterapkan.").setPositiveButton("Bersihkan", new DialogInterface.OnClickListener() {
            @Override // android.content.DialogInterface.OnClickListener
            public void onClick(DialogInterface dialog, int which) {
                EditorActivity.this.suppressDirty = true;
                EditorActivity.this.etTitle.setText("");
                EditorActivity.this.etExcerpt.setText("");
                EditorActivity.this.etContent.setText("");
                EditorActivity.this.suppressDirty = false;
                EditorActivity.this.dirty = true;
                Toast.makeText(EditorActivity.this, "Teks dibersihkan. Tekan Simpan untuk menyimpan perubahan.", 0).show();
            }
        }).setNegativeButton("Batal", null).show();
    }

    /* JADX WARN: Type inference fix 'apply assigned field type' failed
    java.lang.UnsupportedOperationException: ArgType.getObject(), call class: class jadx.core.dex.instructions.args.ArgType$UnknownArg
    	at jadx.core.dex.instructions.args.ArgType.getObject(ArgType.java:596)
    	at jadx.core.dex.attributes.nodes.ClassTypeVarsAttr.getTypeVarsMapFor(ClassTypeVarsAttr.java:35)
    	at jadx.core.dex.nodes.utils.TypeUtils.replaceClassGenerics(TypeUtils.java:177)
    	at jadx.core.dex.visitors.typeinference.FixTypesVisitor.insertExplicitUseCast(FixTypesVisitor.java:397)
    	at jadx.core.dex.visitors.typeinference.FixTypesVisitor.tryFieldTypeWithNewCasts(FixTypesVisitor.java:359)
    	at jadx.core.dex.visitors.typeinference.FixTypesVisitor.applyFieldType(FixTypesVisitor.java:309)
    	at jadx.core.dex.visitors.typeinference.FixTypesVisitor.visit(FixTypesVisitor.java:94)
     */
    private void save() {
        if (this.saving) {
            return;
        }
        String title = this.etTitle.getText().toString().trim();
        String excerpt = this.etExcerpt.getText().toString().trim();
        String content = this.etContent.getText().toString();
        final String status = selectedStatus();
        if (TextUtils.isEmpty(title)) {
            this.etTitle.setError("Judul berita wajib diisi");
            this.etTitle.requestFocus();
            Toast.makeText(this, "Judul berita wajib diisi.", 0).show();
            return;
        }
        if (TextUtils.isEmpty(content.trim())) {
            this.etContent.setError("Isi berita wajib diisi");
            this.etContent.requestFocus();
            Toast.makeText(this, "Isi berita wajib diisi.", 0).show();
            return;
        }
        if ("publish".equals(status) && !this.session.canPublish()) {
            Toast.makeText(this, "Akun Anda belum berwenang menerbitkan langsung.", 1).show();
            return;
        }
        JSONObject jSONObject = new JSONObject();
        try {
            if (this.postId > 0) {
                jSONObject.put("id", this.postId);
            }
            jSONObject.put("title", title);
            jSONObject.put("excerpt", excerpt);
            jSONObject.put("content", content);
            jSONObject.put("status", status);
            JSONArray cats = new JSONArray();
            for (Integer id : this.selectedCategoryIds) {
                if (id != null && id.intValue() > 0) {
                    cats.put(id);
                }
            }
            jSONObject.put("category_ids", cats);
            jSONObject.put("featured_media", this.featuredMediaId);
            this.saving = true;
            this.btnSave.setEnabled(false);
            setBusy(true, "Menyimpan artikel…");
            this.api.savePost(jSONObject, new ApiClient.JsonCallback() { // from class: com.wartaradar.media.EditorActivity.5
                @Override // com.wartaradar.media.ApiClient.JsonCallback
                public void onSuccess(JSONObject data) {
                    String label;
                    EditorActivity.this.saving = false;
                    EditorActivity.this.btnSave.setEnabled(true);
                    EditorActivity.this.setBusy(false, null);
                    EditorActivity.this.dirty = false;
                    if ("publish".equals(status)) {
                        label = "Terbit";
                    } else if ("pending".equals(status)) {
                        label = "Menunggu review";
                    } else {
                        label = "Draft";
                    }
                    Toast.makeText(EditorActivity.this, "Artikel tersimpan (" + label + ").", 1).show();
                    EditorActivity.this.setResult(-1);
                    EditorActivity.this.finish();
                }

                @Override // com.wartaradar.media.ApiClient.JsonCallback
                public void onError(String message, int httpCode) {
                    EditorActivity.this.saving = false;
                    EditorActivity.this.btnSave.setEnabled(true);
                    EditorActivity.this.setBusy(false, null);
                    if (httpCode == 401) {
                        EditorActivity.this.sessionExpired();
                    } else {
                        new AlertDialog.Builder(EditorActivity.this).setTitle("Gagal menyimpan").setMessage(message).setPositiveButton("Tutup", (DialogInterface.OnClickListener) null).show();
                    }
                }
            });
        } catch (Exception e) {
            Toast.makeText(this, "Gagal menyiapkan data artikel.", 1).show();
        }
    }

    /* JADX INFO: Access modifiers changed from: private */
    public void setBusy(boolean busy, String message) {
        this.progressOverlay.setVisibility(busy ? 0 : 8);
        if (message != null) {
            this.tvProgress.setText(message);
        }
    }

    private void handleBack() {
        if (this.saving) {
            return;
        }
        if (this.dirty) {
            new AlertDialog.Builder(this).setTitle("Buang perubahan?").setMessage("Perubahan yang belum disimpan akan hilang.").setPositiveButton("Buang", new DialogInterface.OnClickListener() { // from class: com.wartaradar.media.EditorActivity$$ExternalSyntheticLambda6
                @Override // android.content.DialogInterface.OnClickListener
                public final void onClick(DialogInterface dialogInterface, int i) {
                    EditorActivity.this.lambda$handleBack$7(dialogInterface, i);
                }
            }).setNegativeButton("Lanjut Mengedit", (DialogInterface.OnClickListener) null).show();
        } else {
            finish();
        }
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$handleBack$7(DialogInterface d, int w) {
        finish();
    }

    @Override // android.app.Activity
    public void onBackPressed() {
        handleBack();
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
    protected void onDestroy() {
        this.imagePool.shutdownNow();
        super.onDestroy();
    }

    private int dp(int value) {
        return (int) ((getResources().getDisplayMetrics().density * value) + 0.5f);
    }
}
