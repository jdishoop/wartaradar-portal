package com.wartaradar.media;

import android.app.Activity;
import android.app.DownloadManager;
import android.net.Uri;
import android.os.Bundle;
import android.os.Environment;
import android.text.TextUtils;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.BaseAdapter;
import android.widget.Button;
import android.widget.ListAdapter;
import android.widget.ListView;
import android.widget.TextView;
import android.widget.Toast;
import java.util.ArrayList;
import java.util.List;
import org.json.JSONArray;
import org.json.JSONObject;

/* JADX INFO: loaded from: classes2.dex */
public class SuratTugasActivity extends Activity {
    private SuratAdapter adapter;
    private ApiClient api;
    private TextView empty;
    private final List<JSONObject> items = new ArrayList();
    private SessionManager session;

    @Override // android.app.Activity
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        this.session = new SessionManager(this);
        this.api = new ApiClient(this, this.session);
        setContentView(R.layout.activity_surat_tugas);
        this.empty = (TextView) findViewById(R.id.tvEmptySurat);
        this.adapter = new SuratAdapter();
        ((ListView) findViewById(R.id.lvSurat)).setAdapter((ListAdapter) this.adapter);
        load();
    }

    private void load() {
        this.api.listSuratTugas(new ApiClient.JsonCallback() { // from class: com.wartaradar.media.SuratTugasActivity.1
            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onSuccess(JSONObject data) {
                SuratTugasActivity.this.items.clear();
                JSONArray array = data.optJSONArray("items");
                if (array != null) {
                    for (int i = 0; i < array.length(); i++) {
                        JSONObject item = array.optJSONObject(i);
                        if (item != null) {
                            SuratTugasActivity.this.items.add(item);
                        }
                    }
                }
                SuratTugasActivity.this.adapter.notifyDataSetChanged();
                SuratTugasActivity.this.empty.setText(SuratTugasActivity.this.items.isEmpty() ? "Belum ada surat tugas." : "");
                SuratTugasActivity.this.empty.setVisibility(SuratTugasActivity.this.items.isEmpty() ? 0 : 8);
            }

            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onError(String message, int httpCode) {
                SuratTugasActivity.this.empty.setText(message);
                SuratTugasActivity.this.empty.setVisibility(0);
            }
        });
    }

    /* JADX INFO: Access modifiers changed from: private */
    public void download(JSONObject item) {
        String url = item.optString("download_url", "");
        if (TextUtils.isEmpty(url)) {
            Toast.makeText(this, "URL PDF tidak tersedia.", 0).show();
            return;
        }
        DownloadManager.Request request = new DownloadManager.Request(Uri.parse(url));
        request.setTitle("Surat Tugas WartaRadar");
        request.setDescription(item.optString("title", "Surat tugas"));
        request.setMimeType("application/pdf");
        request.addRequestHeader("Authorization", "Bearer " + this.session.getToken());
        request.addRequestHeader("X-WartaRadar-Token", this.session.getToken());
        request.setNotificationVisibility(1);
        request.setDestinationInExternalFilesDir(this, Environment.DIRECTORY_DOWNLOADS, "surat-tugas-" + item.optInt("id", 0) + ".pdf");
        DownloadManager manager = (DownloadManager) getSystemService("download");
        if (manager != null) {
            manager.enqueue(request);
            Toast.makeText(this, "Surat tugas sedang diunduh.", 0).show();
        }
    }

    /* JADX INFO: Access modifiers changed from: private */
    final class SuratAdapter extends BaseAdapter {
        private SuratAdapter() {
        }

        @Override // android.widget.Adapter
        public int getCount() {
            return SuratTugasActivity.this.items.size();
        }

        @Override // android.widget.Adapter
        public JSONObject getItem(int position) {
            return (JSONObject) SuratTugasActivity.this.items.get(position);
        }

        @Override // android.widget.Adapter
        public long getItemId(int position) {
            return ((JSONObject) SuratTugasActivity.this.items.get(position)).optInt("id", position);
        }

        @Override // android.widget.Adapter
        public View getView(int position, View convertView, ViewGroup parent) {
            View view = convertView;
            if (view == null) {
                view = LayoutInflater.from(SuratTugasActivity.this).inflate(R.layout.item_surat_tugas, parent, false);
            }
            final JSONObject item = getItem(position);
            ((TextView) view.findViewById(R.id.tvSuratTitle)).setText(item.optString("title", "Surat Tugas"));
            String info = "Nomor: " + item.optString("number", "-") + "\nTanggal: " + item.optString("date", "-") + "\nTujuan: " + item.optString("destination", "-");
            ((TextView) view.findViewById(R.id.tvSuratInfo)).setText(info);
            Button download = (Button) view.findViewById(R.id.btnDownloadSurat);
            download.setOnClickListener(new View.OnClickListener() { // from class: com.wartaradar.media.SuratTugasActivity$SuratAdapter$$ExternalSyntheticLambda0
                @Override // android.view.View.OnClickListener
                public final void onClick(View view2) {
                    SuratAdapter.this.lambda$getView$0(item, view2);
                }
            });
            return view;
        }

        /* JADX INFO: Access modifiers changed from: private */
        public /* synthetic */ void lambda$getView$0(JSONObject item, View v) {
            SuratTugasActivity.this.download(item);
        }
    }
}
