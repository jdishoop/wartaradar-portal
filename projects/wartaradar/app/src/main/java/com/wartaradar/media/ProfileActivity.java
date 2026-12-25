package com.wartaradar.media;

import android.app.Activity;
import android.app.DownloadManager;
import android.content.Intent;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Environment;
import android.text.TextUtils;
import android.view.View;
import android.widget.Button;
import android.widget.ImageView;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;
import org.json.JSONObject;

/* JADX INFO: loaded from: classes2.dex */
public class ProfileActivity extends Activity {
    private ApiClient api;
    private Button btnDownloadCard;
    private ImageView ivProfile;
    private ProgressBar progress;
    private SessionManager session;
    private TextView tvIdCard;
    private TextView tvJabatan;
    private TextView tvMasaAktif;
    private TextView tvName;
    private TextView tvRole;
    private TextView tvUsername;

    @Override // android.app.Activity
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        this.session = new SessionManager(this);
        if (!this.session.isLoggedIn()) {
            finish();
            return;
        }
        this.api = new ApiClient(this, this.session);
        setContentView(R.layout.activity_profile);
        requestNotificationPermission();
        this.ivProfile = (ImageView) findViewById(R.id.ivProfile);
        this.tvName = (TextView) findViewById(R.id.tvName);
        this.tvUsername = (TextView) findViewById(R.id.tvUsername);
        this.tvRole = (TextView) findViewById(R.id.tvRole);
        this.tvJabatan = (TextView) findViewById(R.id.tvJabatan);
        this.tvIdCard = (TextView) findViewById(R.id.tvIdCard);
        this.tvMasaAktif = (TextView) findViewById(R.id.tvMasaAktif);
        this.progress = (ProgressBar) findViewById(R.id.progressProfile);
        this.btnDownloadCard = (Button) findViewById(R.id.btnDownloadCard);
        this.btnDownloadCard.setOnClickListener(new View.OnClickListener() { // from class: com.wartaradar.media.ProfileActivity$$ExternalSyntheticLambda0
            @Override // android.view.View.OnClickListener
            public final void onClick(View view) {
                ProfileActivity.this.lambda$onCreate$0(view);
            }
        });
        findViewById(R.id.btnSuratTugas).setOnClickListener(new View.OnClickListener() { // from class: com.wartaradar.media.ProfileActivity$$ExternalSyntheticLambda1
            @Override // android.view.View.OnClickListener
            public final void onClick(View view) {
                ProfileActivity.this.lambda$onCreate$1(view);
            }
        });
        loadProfile();
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$onCreate$0(View v) {
        downloadCard();
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$onCreate$1(View v) {
        startActivity(new Intent(this, (Class<?>) SuratTugasActivity.class));
    }

    private void loadProfile() {
        this.progress.setVisibility(0);
        this.api.profile(new ApiClient.JsonCallback() { // from class: com.wartaradar.media.ProfileActivity.1
            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onSuccess(JSONObject data) {
                ProfileActivity.this.progress.setVisibility(8);
                ProfileActivity.this.session.updateUser(data);
                String name = data.optString("name", ProfileActivity.this.session.displayName());
                ProfileActivity.this.tvName.setText(TextUtils.isEmpty(name) ? "Pengguna WartaRadar" : name);
                ProfileActivity.this.tvUsername.setText("@" + data.optString("username", ""));
                ProfileActivity.this.tvRole.setText(data.optString("role", "subscriber"));
                ProfileActivity.this.tvJabatan.setText("Jabatan: " + ProfileActivity.valueOrDash(data.optString("jabatan", "")));
                ProfileActivity.this.tvIdCard.setText("Nomor ID: " + ProfileActivity.valueOrDash(data.optString("id_card", "")));
                ProfileActivity.this.tvMasaAktif.setText("Masa aktif: " + ProfileActivity.valueOrDash(data.optString("masa_aktif", "")));
                String photo = data.optString("photo_url", "");
                if (!TextUtils.isEmpty(photo)) {
                    ImageLoader.load(photo, ProfileActivity.this.ivProfile);
                }
                ProfileActivity.this.btnDownloadCard.setEnabled(data.optBoolean("has_card", false));
            }

            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onError(String message, int httpCode) {
                ProfileActivity.this.progress.setVisibility(8);
                if (httpCode == 401) {
                    ProfileActivity.this.session.clear();
                    Toast.makeText(ProfileActivity.this, "Sesi berakhir. Silakan masuk kembali.", 1).show();
                    ProfileActivity.this.finish();
                    return;
                }
                Toast.makeText(ProfileActivity.this, message, 1).show();
            }
        });
    }

    private void downloadCard() {
        String id = this.session.getUser() != null ? this.session.getUser().optString("id_card", "kartu") : "kartu";
        String url = this.session.getServerUrl() + "/wp-json/wartaradar/v1/profile/id-card";
        DownloadManager.Request request = new DownloadManager.Request(Uri.parse(url));
        request.setTitle("Kartu Tanda Pengenal WartaRadar");
        request.setDescription("Mengunduh kartu tanda pengenal PDF");
        request.setMimeType("application/pdf");
        request.addRequestHeader("Authorization", "Bearer " + this.session.getToken());
        request.addRequestHeader("X-WartaRadar-Token", this.session.getToken());
        request.setNotificationVisibility(1);
        request.setDestinationInExternalFilesDir(this, Environment.DIRECTORY_DOWNLOADS, "kartu-tanda-pengenal-" + id.replaceAll("[^A-Za-z0-9._-]", "_") + ".pdf");
        DownloadManager manager = (DownloadManager) getSystemService("download");
        if (manager == null) {
            Toast.makeText(this, "Pengunduh perangkat tidak tersedia.", 1).show();
        } else {
            manager.enqueue(request);
            Toast.makeText(this, "Kartu sedang diunduh.", 0).show();
        }
    }

    private void requestNotificationPermission() {
        if (Build.VERSION.SDK_INT >= 33 && checkSelfPermission("android.permission.POST_NOTIFICATIONS") != 0) {
            requestPermissions(new String[]{"android.permission.POST_NOTIFICATIONS"}, 4101);
        }
    }

    /* JADX INFO: Access modifiers changed from: private */
    public static String valueOrDash(String value) {
        return TextUtils.isEmpty(value) ? "-" : value;
    }
}
