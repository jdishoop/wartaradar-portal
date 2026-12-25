package com.wartaradar.media;

import android.graphics.Bitmap;
import android.graphics.BitmapFactory;
import android.os.Handler;
import android.os.Looper;
import android.util.LruCache;
import android.widget.ImageView;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/* JADX INFO: loaded from: classes2.dex */
public final class ImageLoader {
    private static final LruCache<String, Bitmap> CACHE;
    private static final ExecutorService POOL = Executors.newFixedThreadPool(3);
    private static final Handler MAIN = new Handler(Looper.getMainLooper());

    static {
        int maxKb = (int) ((Runtime.getRuntime().maxMemory() / 1024) / 8);
        CACHE = new LruCache<String, Bitmap>(maxKb) { // from class: com.wartaradar.media.ImageLoader.1
            /* JADX INFO: Access modifiers changed from: protected */
            @Override // android.util.LruCache
            public int sizeOf(String key, Bitmap value) {
                return value.getByteCount() / 1024;
            }
        };
    }

    private ImageLoader() {
    }

    public static void load(final String url, final ImageView view) {
        if (view == null) {
            return;
        }
        if (url == null || url.isEmpty()) {
            view.setTag(null);
            view.setImageDrawable(null);
            return;
        }
        view.setTag(url);
        Bitmap cached = CACHE.get(url);
        if (cached != null) {
            view.setImageBitmap(cached);
        } else {
            view.setImageDrawable(null);
            POOL.execute(new Runnable() { // from class: com.wartaradar.media.ImageLoader$$ExternalSyntheticLambda0
                @Override // java.lang.Runnable
                public final void run() {
                    ImageLoader.lambda$load$1(url, view);
                }
            });
        }
    }

    static /* synthetic */ void lambda$load$1(final String url, final ImageView view) {
        final Bitmap bitmap = download(url);
        if (bitmap != null) {
            CACHE.put(url, bitmap);
        }
        MAIN.post(new Runnable() { // from class: com.wartaradar.media.ImageLoader$$ExternalSyntheticLambda1
            @Override // java.lang.Runnable
            public final void run() {
                ImageLoader.lambda$load$0(bitmap, url, view);
            }
        });
    }

    static /* synthetic */ void lambda$load$0(Bitmap bitmap, String url, ImageView view) {
        if (bitmap != null && url.equals(view.getTag())) {
            view.setImageBitmap(bitmap);
        }
    }

    private static Bitmap download(String url) {
        HttpURLConnection conn = null;
        try {
            URL u = new URL(url);
            conn = (HttpURLConnection) u.openConnection();
            conn.setConnectTimeout(15000);
            conn.setReadTimeout(20000);
            conn.setInstanceFollowRedirects(true);
            conn.setRequestProperty("User-Agent", "WartaRadarMediaApp/1.0");
            InputStream is = conn.getInputStream();
            try {
                Bitmap bitmapDecodeStream = BitmapFactory.decodeStream(is);
                if (is != null) {
                    is.close();
                }
                if (conn != null) {
                    conn.disconnect();
                }
                return bitmapDecodeStream;
            } catch (Throwable th) {
                if (is != null) {
                    try {
                        is.close();
                    } catch (Throwable th2) {
                        th.addSuppressed(th2);
                    }
                }
                throw th;
            }
        } catch (Exception e) {
            if (conn == null) {
                return null;
            }
            conn.disconnect();
            return null;
        } catch (Throwable th3) {
            if (conn != null) {
                conn.disconnect();
            }
            throw th3;
        }
    }
}
