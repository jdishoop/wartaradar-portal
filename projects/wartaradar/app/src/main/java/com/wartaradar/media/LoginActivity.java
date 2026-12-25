package com.wartaradar.media;

import android.app.Activity;
import android.content.Intent;
import android.os.Build;
import android.os.Bundle;
import android.text.TextUtils;
import android.view.KeyEvent;
import android.view.View;
import android.view.inputmethod.InputMethodManager;
import android.widget.Button;
import android.widget.EditText;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;
import org.json.JSONObject;

/* JADX INFO: loaded from: classes2.dex */
public class LoginActivity extends Activity {
    private ApiClient api;
    private Button btnLogin;
    private EditText etPassword;
    private EditText etServer;
    private EditText etUsername;
    private ProgressBar progressLogin;
    private SessionManager session;
    private TextView tvLoginError;

    @Override // android.app.Activity
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        this.session = new SessionManager(this);
        this.api = new ApiClient(this, this.session);
        if (this.session.isLoggedIn()) {
            openMain();
            return;
        }
        setContentView(R.layout.activity_login);
        this.etUsername = (EditText) findViewById(R.id.etUsername);
        this.etPassword = (EditText) findViewById(R.id.etPassword);
        this.etServer = (EditText) findViewById(R.id.etServer);
        this.btnLogin = (Button) findViewById(R.id.btnLogin);
        this.progressLogin = (ProgressBar) findViewById(R.id.progressLogin);
        this.tvLoginError = (TextView) findViewById(R.id.tvLoginError);
        this.etServer.setText(this.session.getServerUrl());
        this.btnLogin.setOnClickListener(new View.OnClickListener() { // from class: com.wartaradar.media.LoginActivity$$ExternalSyntheticLambda0
            @Override // android.view.View.OnClickListener
            public final void onClick(View view) {
                LoginActivity.this.lambda$onCreate$0(view);
            }
        });
        this.etPassword.setOnEditorActionListener(new TextView.OnEditorActionListener() { // from class: com.wartaradar.media.LoginActivity$$ExternalSyntheticLambda1
            @Override // android.widget.TextView.OnEditorActionListener
            public final boolean onEditorAction(TextView textView, int i, KeyEvent keyEvent) {
                return LoginActivity.this.lambda$onCreate$1(textView, i, keyEvent);
            }
        });
        UpdateManager.check(this, this.api);
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ void lambda$onCreate$0(View v) {
        doLogin();
    }

    /* JADX INFO: Access modifiers changed from: private */
    public /* synthetic */ boolean lambda$onCreate$1(TextView v, int actionId, KeyEvent event) {
        if (actionId == 6) {
            doLogin();
            return true;
        }
        return false;
    }

    private void doLogin() {
        final String username = this.etUsername.getText().toString().trim();
        String password = this.etPassword.getText().toString();
        if (TextUtils.isEmpty(username)) {
            this.etUsername.setError("Username wajib diisi");
            this.etUsername.requestFocus();
        } else {
            if (TextUtils.isEmpty(password)) {
                this.etPassword.setError("Password wajib diisi");
                this.etPassword.requestFocus();
                return;
            }
            final String server = SessionManager.normalizeServer(this.etServer.getText().toString());
            this.etServer.setText(server);
            hideKeyboard();
            setLoading(true, null);
            String device = "Android " + Build.MANUFACTURER + " " + Build.MODEL;
            this.api.login(server, username, password, device, new ApiClient.JsonCallback() { // from class: com.wartaradar.media.LoginActivity.1
                @Override // com.wartaradar.media.ApiClient.JsonCallback
                public void onSuccess(JSONObject data) {
                    String token = data.optString("token", "");
                    JSONObject user = data.optJSONObject("user");
                    if (TextUtils.isEmpty(token) || user == null) {
                        LoginActivity.this.setLoading(false, "Respons login dari server tidak valid.");
                        return;
                    }
                    LoginActivity.this.session.saveLogin(server, token, user);
                    LoginActivity.this.setLoading(false, null);
                    Toast.makeText(LoginActivity.this, "Selamat datang, " + user.optString("name", username), 0).show();
                    LoginActivity.this.openMain();
                }

                @Override // com.wartaradar.media.ApiClient.JsonCallback
                public void onError(String message, int httpCode) {
                    LoginActivity.this.setLoading(false, message);
                }
            });
        }
    }

    /* JADX INFO: Access modifiers changed from: private */
    public void setLoading(boolean loading, String error) {
        this.progressLogin.setVisibility(loading ? 0 : 8);
        this.btnLogin.setEnabled(!loading);
        this.btnLogin.setText(loading ? "Memproses…" : getString(R.string.btn_login));
        if (loading) {
            this.tvLoginError.setVisibility(8);
        } else if (!TextUtils.isEmpty(error)) {
            this.tvLoginError.setText(error);
            this.tvLoginError.setVisibility(0);
        }
    }

    private void hideKeyboard() {
        InputMethodManager imm;
        View v = getCurrentFocus();
        if (v != null && (imm = (InputMethodManager) getSystemService("input_method")) != null) {
            imm.hideSoftInputFromWindow(v.getWindowToken(), 0);
        }
    }

    /* JADX INFO: Access modifiers changed from: private */
    public void openMain() {
        startActivity(new Intent(this, (Class<?>) MainActivity.class));
        finish();
    }
}
