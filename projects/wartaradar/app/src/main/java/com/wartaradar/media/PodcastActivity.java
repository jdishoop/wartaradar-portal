package com.wartaradar.media;

import android.app.Activity;
import android.os.Bundle;
import android.text.TextUtils;
import android.view.View;
import android.widget.AdapterView;
import android.widget.ArrayAdapter;
import android.widget.Button;
import android.widget.EditText;
import android.widget.Spinner;
import android.widget.SpinnerAdapter;
import android.widget.TextView;
import android.widget.Toast;
import java.util.ArrayList;
import java.util.List;
import org.json.JSONArray;
import org.json.JSONObject;

/* JADX INFO: loaded from: classes2.dex */
public class PodcastActivity extends Activity {
    private ApiClient api;
    private EditText description;
    private Button save;
    private Spinner series;
    private final List<JSONObject> seriesItems = new ArrayList();
    private EditText seriesName;
    private SessionManager session;
    private EditText title;
    private Spinner type;
    private EditText url;

    @Override // android.app.Activity
    protected void onCreate(Bundle state) {
        String str;
        super.onCreate(state);
        this.session = new SessionManager(this);
        if (!this.session.canManagePodcast()) {
            finish();
            return;
        }
        this.api = new ApiClient(this, this.session);
        setContentView(R.layout.activity_podcast);
        this.title = (EditText) findViewById(R.id.etPodcastTitle);
        this.description = (EditText) findViewById(R.id.etPodcastDescription);
        this.url = (EditText) findViewById(R.id.etPodcastUrl);
        this.seriesName = (EditText) findViewById(R.id.etPodcastSeriesName);
        this.type = (Spinner) findViewById(R.id.spPodcastType);
        this.series = (Spinner) findViewById(R.id.spPodcastSeries);
        this.save = (Button) findViewById(R.id.btnSavePodcast);
        this.type.setAdapter((SpinnerAdapter) new ArrayAdapter(this, android.R.layout.simple_spinner_dropdown_item, new String[]{"Suara / Audio", "Video"}));
        loadSeries();
        this.series.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() { // from class: com.wartaradar.media.PodcastActivity.1
            @Override // android.widget.AdapterView.OnItemSelectedListener
            public void onNothingSelected(AdapterView<?> parent) {
            }

            @Override // android.widget.AdapterView.OnItemSelectedListener
            public void onItemSelected(AdapterView<?> parent, View view, int position, long id) {
                PodcastActivity.this.seriesName.setVisibility(position == 0 ? 0 : 8);
            }
        });
        this.save.setOnClickListener(new View.OnClickListener() { // from class: com.wartaradar.media.PodcastActivity$$ExternalSyntheticLambda0
            @Override // android.view.View.OnClickListener
            public final void onClick(View view) {
                PodcastActivity.this.lambda$onCreate$0(view);
            }
        });
        TextView status = (TextView) findViewById(R.id.tvPodcastStatus);
        if (this.session.canPublishPodcast()) {
            str = "Anda dapat menerbitkan podcast langsung.";
        } else {
            str = "Podcast akan disimpan sebagai draft sesuai aturan WartaRadar Core.";
        }
        status.setText(str);
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$onCreate$0(View v) {
        savePodcast();
    }

    private void loadSeries() {
        this.api.listPodcastSeries(new ApiClient.JsonCallback() { // from class: com.wartaradar.media.PodcastActivity.2
            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onSuccess(JSONObject data) {
                PodcastActivity.this.seriesItems.clear();
                List<String> labels = new ArrayList<>();
                labels.add("Buat serial baru");
                JSONArray items = data.optJSONArray("items");
                if (items != null) {
                    for (int i = 0; i < items.length(); i++) {
                        JSONObject item = items.optJSONObject(i);
                        if (item != null) {
                            PodcastActivity.this.seriesItems.add(item);
                            labels.add(item.optString("title", "Serial podcast"));
                        }
                    }
                }
                PodcastActivity.this.series.setAdapter((SpinnerAdapter) new ArrayAdapter(PodcastActivity.this, android.R.layout.simple_spinner_dropdown_item, labels));
            }

            @Override // com.wartaradar.media.ApiClient.JsonCallback
            public void onError(String message, int code) {
                PodcastActivity.this.series.setAdapter((SpinnerAdapter) new ArrayAdapter(PodcastActivity.this, android.R.layout.simple_spinner_dropdown_item, new String[]{"Buat serial baru"}));
            }
        });
    }

    private void savePodcast() {
        String titleText = this.title.getText().toString().trim();
        String urlText = this.url.getText().toString().trim();
        String seriesText = this.seriesName.getText().toString().trim();
        if (TextUtils.isEmpty(titleText) || TextUtils.isEmpty(urlText)) {
            Toast.makeText(this, "Judul dan URL media wajib diisi.", 1).show();
            return;
        }
        int selected = this.series.getSelectedItemPosition();
        JSONObject body = new JSONObject();
        try {
            body.put("title", titleText);
            body.put("description", this.description.getText().toString().trim());
            body.put("media_url", urlText);
            body.put("media_type", this.type.getSelectedItemPosition() == 1 ? "video" : "audio");
            body.put("status", this.session.canPublishPodcast() ? "publish" : "draft");
            if (selected <= 0) {
                if (!TextUtils.isEmpty(seriesText)) {
                    body.put("series_mode", "new");
                    body.put("series_title", seriesText);
                } else {
                    Toast.makeText(this, "Nama serial baru wajib diisi.", 1).show();
                    return;
                }
            } else {
                JSONObject item = this.seriesItems.get(selected - 1);
                body.put("series_mode", "existing");
                body.put("series_id", item.optString("id", ""));
            }
            this.save.setEnabled(false);
            this.api.savePodcast(body, new ApiClient.JsonCallback() { // from class: com.wartaradar.media.PodcastActivity.3
                @Override // com.wartaradar.media.ApiClient.JsonCallback
                public void onSuccess(JSONObject data) {
                    Toast.makeText(PodcastActivity.this, "Podcast berhasil disimpan.", 1).show();
                    PodcastActivity.this.finish();
                }

                @Override // com.wartaradar.media.ApiClient.JsonCallback
                public void onError(String message, int code) {
                    PodcastActivity.this.save.setEnabled(true);
                    Toast.makeText(PodcastActivity.this, message, 1).show();
                }
            });
        } catch (Exception e) {
            Toast.makeText(this, "Data podcast tidak valid.", 1).show();
        }
    }
}
