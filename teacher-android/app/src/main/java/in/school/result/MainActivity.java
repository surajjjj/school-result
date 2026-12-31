package in.school.result;

import android.annotation.SuppressLint;
import android.app.Activity;
import android.app.DownloadManager;
import android.content.ActivityNotFoundException;
import android.content.ContentValues;
import android.content.Context;
import android.content.Intent;
import android.graphics.Color;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.CancellationSignal;
import android.os.Environment;
import android.os.ParcelFileDescriptor;
import android.print.PageRange;
import android.print.PrintAttributes;
import android.print.PrintDocumentAdapter;
import android.print.PrintDocumentInfo;
import android.print.PrintManager;
import android.provider.MediaStore;
import android.util.Base64;
import android.webkit.CookieManager;
import android.webkit.JavascriptInterface;
import android.webkit.URLUtil;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Toast;
import java.io.File;
import java.io.FileOutputStream;
import java.io.IOException;
import java.io.OutputStream;

public class MainActivity extends Activity {
    private static final int PICK = 7;
    private WebView web;
    private ValueCallback<Uri[]> picking;
    private final String host = Uri.parse(BuildConfig.APP_URL).getHost();

    @SuppressLint({ "SetJavaScriptEnabled", "AddJavascriptInterface" })
    @Override protected void onCreate(Bundle state) {
        super.onCreate(state);
        web = new WebView(this);
        web.setBackgroundColor(Color.WHITE);
        setContentView(web);
        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setAllowFileAccess(false);
        CookieManager.getInstance().setAcceptCookie(true);
        web.addJavascriptInterface(new Bridge(), "AndroidApp");
        web.setWebViewClient(new WebViewClient() {
            @Override public boolean shouldOverrideUrlLoading(WebView v, WebResourceRequest r) {
                Uri u = r.getUrl();
                if ("https".equals(u.getScheme()) && host.equalsIgnoreCase(u.getHost())) return false;
                try { startActivity(new Intent(Intent.ACTION_VIEW, u)); } catch (ActivityNotFoundException e) { say("Ye link nahi khul raha"); }
                return true;   // other sites never open inside the app
            }
            @Override public void onReceivedError(WebView v, WebResourceRequest r, WebResourceError e) {
                if (!r.isForMainFrame()) return;
                String h = "<meta name=viewport content='width=device-width'><body style='font:17px sans-serif;text-align:center;padding:30vh 24px;color:#10231f'><h2>Internet nahi hai</h2><p>Net chalu karke dobara kholo. Bhare hue marks phone mein safe hain.</p><a href='" + BuildConfig.APP_URL + "/' style='display:inline-block;background:#f3b02f;color:#2b1c00;padding:14px 28px;border-radius:12px;text-decoration:none;font-weight:bold'>Dobara kholo</a>";
                v.loadDataWithBaseURL(null, h, "text/html", "utf-8", null);
            }
        });
        web.setWebChromeClient(new WebChromeClient() {
            @Override public boolean onShowFileChooser(WebView v, ValueCallback<Uri[]> cb, FileChooserParams p) {
                if (picking != null) picking.onReceiveValue(null);
                picking = cb;
                Intent i = new Intent(Intent.ACTION_GET_CONTENT).addCategory(Intent.CATEGORY_OPENABLE);
                String[] t = p.getAcceptTypes();
                i.setType(t != null && t.length > 0 && t[0].startsWith("image") ? "image/*" : "*/*");
                try { startActivityForResult(i, PICK); } catch (ActivityNotFoundException e) { picking = null; return false; }
                return true;
            }
        });
        web.setDownloadListener((url, agent, disposition, mime, size) -> {
            if (!host.equalsIgnoreCase(Uri.parse(url).getHost())) return;
            String name = URLUtil.guessFileName(url, disposition, mime);
            DownloadManager.Request q = new DownloadManager.Request(Uri.parse(url));
            q.addRequestHeader("Cookie", CookieManager.getInstance().getCookie(url));
            q.setTitle(name).setMimeType(mime).setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);
            if (Build.VERSION.SDK_INT >= 29) q.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, name);
            else q.setDestinationInExternalFilesDir(this, Environment.DIRECTORY_DOWNLOADS, name);
            ((DownloadManager) getSystemService(Context.DOWNLOAD_SERVICE)).enqueue(q);
            say("Download shuru hua");
        });
        if (state == null) web.loadUrl(BuildConfig.APP_URL + "/"); else web.restoreState(state);
    }

    @Override protected void onSaveInstanceState(Bundle o) { super.onSaveInstanceState(o); web.saveState(o); }
    @Override protected void onPause() { super.onPause(); CookieManager.getInstance().flush(); }
    @Override protected void onActivityResult(int code, int result, Intent d) {
        super.onActivityResult(code, result, d);
        if (code != PICK || picking == null) return;
        picking.onReceiveValue(result == RESULT_OK && d != null && d.getData() != null ? new Uri[] { d.getData() } : null);
        picking = null;
    }
    @SuppressWarnings("deprecation")
    @Override public void onBackPressed() { if (web.canGoBack()) web.goBack(); else super.onBackPressed(); }

    private void say(String t) { runOnUiThread(() -> Toast.makeText(this, t, Toast.LENGTH_LONG).show()); }

    private class Bridge {
        /** mode: share, save or print. */
        @JavascriptInterface public void file(String base64, String name, String mime, String mode) {
            try {
                byte[] b = Base64.decode(base64, Base64.DEFAULT);
                String n = name.replaceAll("[\\\\/:*?\"<>|]", "_");
                if ("print".equals(mode)) { runOnUiThread(() -> print(b, n)); return; }
                if ("save".equals(mode) && Build.VERSION.SDK_INT >= 29) { save(b, n, mime); return; }
                File dir = new File(getCacheDir(), "share");
                File[] old = dir.listFiles();
                if (old != null) for (File f : old) f.delete();
                dir.mkdirs();
                try (FileOutputStream o = new FileOutputStream(new File(dir, n))) { o.write(b); }
                Uri u = new Uri.Builder().scheme("content").authority(getPackageName() + ".files").appendPath(n).build();
                Intent i = new Intent(Intent.ACTION_SEND).setType(mime).putExtra(Intent.EXTRA_STREAM, u).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                i.setClipData(android.content.ClipData.newRawUri(n, u));
                runOnUiThread(() -> startActivity(Intent.createChooser(i, n)));
            } catch (Exception e) { say("File nahi bani. Dobara try karo."); }
        }
    }
    private void save(byte[] b, String name, String mime) throws IOException {
        if (Build.VERSION.SDK_INT < 29) return;
        ContentValues v = new ContentValues();
        v.put(MediaStore.MediaColumns.DISPLAY_NAME, name);
        v.put(MediaStore.MediaColumns.MIME_TYPE, mime);
        v.put(MediaStore.MediaColumns.RELATIVE_PATH, Environment.DIRECTORY_DOWNLOADS);
        Uri u = getContentResolver().insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, v);
        if (u == null) throw new IOException("insert");
        try (OutputStream o = getContentResolver().openOutputStream(u)) { if (o == null) throw new IOException("open"); o.write(b); }
        say("Downloads mein save ho gayi: " + name);
    }
    private void print(byte[] b, String name) {
        PrintManager m = (PrintManager) getSystemService(Context.PRINT_SERVICE);
        m.print(name, new PrintDocumentAdapter() {
            @Override public void onLayout(PrintAttributes a, PrintAttributes n, CancellationSignal c, LayoutResultCallback cb, Bundle x) {
                if (c.isCanceled()) { cb.onLayoutCancelled(); return; }
                cb.onLayoutFinished(new PrintDocumentInfo.Builder(name).setContentType(PrintDocumentInfo.CONTENT_TYPE_DOCUMENT).build(), !n.equals(a));
            }
            @Override public void onWrite(PageRange[] p, ParcelFileDescriptor d, CancellationSignal c, WriteResultCallback cb) {
                try (FileOutputStream o = new FileOutputStream(d.getFileDescriptor())) { o.write(b); cb.onWriteFinished(new PageRange[] { PageRange.ALL_PAGES }); }
                catch (IOException e) { cb.onWriteFailed(e.getMessage()); }
            }
        }, new PrintAttributes.Builder().setMediaSize(PrintAttributes.MediaSize.ISO_A4).build());
    }
}
