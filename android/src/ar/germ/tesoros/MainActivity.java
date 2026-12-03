package ar.germ.tesoros;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.ActivityNotFoundException;
import android.content.ClipData;
import android.content.ContentValues;
import android.content.Context;
import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;
import android.print.PrintAttributes;
import android.print.PrintManager;
import android.provider.MediaStore;
import android.speech.RecognizerIntent;
import android.speech.tts.TextToSpeech;
import android.webkit.CookieManager;
import android.webkit.JavascriptInterface;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Toast;

import org.json.JSONObject;

import java.util.Locale;

/** La app es una ventana a la página, más lo que la ventana no trae sola: cámara, voz, dictado, PDF y compartir. */
public class MainActivity extends Activity {
    private static final String HOST = "mistesoros.rf.gd";
    private static final String START = "https://" + HOST + "/app.php";
    private static final int PICK = 1, CAMERA = 2, LISTEN = 3;

    private WebView web;
    private TextToSpeech tts;
    private boolean ttsReady;
    private ValueCallback<Uri[]> fileCallback;
    private Uri cameraUri;

    @Override
    protected void onCreate(Bundle saved) {
        super.onCreate(saved);
        web = new WebView(this);
        setContentView(web);

        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setDatabaseEnabled(true);
        s.setAllowFileAccess(false);
        CookieManager.getInstance().setAcceptCookie(true);

        tts = new TextToSpeech(this, status -> {
            if (status != TextToSpeech.SUCCESS) return;
            int r = tts.setLanguage(new Locale("es", "AR"));
            if (r < 0) r = tts.setLanguage(new Locale("es", "US"));
            ttsReady = r >= 0;
        });

        web.addJavascriptInterface(new Bridge(), "AndroidApp");
        web.setWebViewClient(new Client());
        web.setWebChromeClient(new Chrome());

        if (saved == null || web.restoreState(saved) == null) web.loadUrl(START);
    }

    /** Solo la propia página se abre adentro; WhatsApp, mail y otros sitios van a su app. */
    private class Client extends WebViewClient {
        @Override
        public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
            Uri u = request.getUrl();
            if ("https".equals(u.getScheme()) && HOST.equals(u.getHost())) return false;
            open(new Intent(Intent.ACTION_VIEW, u));
            return true;
        }

        @Override
        public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
            if (!request.isForMainFrame()) return;
            new AlertDialog.Builder(MainActivity.this)
                    .setMessage("No se pudo abrir la página. Revisá la conexión a internet.\n\n" + error.getDescription())
                    .setPositiveButton("Reintentar", (d, w) -> web.loadUrl(START))
                    .setNegativeButton("Salir", (d, w) -> finish())
                    .setCancelable(false)
                    .show();
        }
    }

    private class Chrome extends WebChromeClient {
        @Override
        public boolean onShowFileChooser(WebView view, ValueCallback<Uri[]> callback, FileChooserParams params) {
            if (fileCallback != null) fileCallback.onReceiveValue(null);
            fileCallback = callback;
            try {
                if (params.isCaptureEnabled()) {
                    ContentValues v = new ContentValues();
                    v.put(MediaStore.Images.Media.DISPLAY_NAME, "tesoro_" + System.currentTimeMillis() + ".jpg");
                    v.put(MediaStore.Images.Media.MIME_TYPE, "image/jpeg");
                    cameraUri = getContentResolver().insert(MediaStore.Images.Media.EXTERNAL_CONTENT_URI, v);
                    Intent i = new Intent(MediaStore.ACTION_IMAGE_CAPTURE);
                    i.putExtra(MediaStore.EXTRA_OUTPUT, cameraUri);
                    i.setClipData(ClipData.newRawUri("foto", cameraUri));
                    i.addFlags(Intent.FLAG_GRANT_WRITE_URI_PERMISSION | Intent.FLAG_GRANT_READ_URI_PERMISSION);
                    startActivityForResult(i, CAMERA);
                } else {
                    Intent i = new Intent(Intent.ACTION_GET_CONTENT);
                    i.addCategory(Intent.CATEGORY_OPENABLE);
                    i.setType("image/*");
                    i.putExtra(Intent.EXTRA_ALLOW_MULTIPLE, params.getMode() == FileChooserParams.MODE_OPEN_MULTIPLE);
                    startActivityForResult(Intent.createChooser(i, "Elegir fotos"), PICK);
                }
            } catch (RuntimeException e) {      // sin app de cámara o de galería
                dropCameraFile();
                fileCallback = null;
                Toast.makeText(MainActivity.this, "No se pudo abrir la cámara o la galería", Toast.LENGTH_LONG).show();
                return false;
            }
            return true;
        }
    }

    /** Lo que la página puede pedirle a la app (ver el bloque «AndroidApp» en common.js). */
    private class Bridge {
        @JavascriptInterface
        public void speak(String text, float rate) {
            runOnUiThread(() -> {
                if (!ttsReady) {
                    Toast.makeText(MainActivity.this, "Este teléfono no tiene voz en español", Toast.LENGTH_LONG).show();
                    return;
                }
                tts.setSpeechRate(rate);
                tts.speak(text, TextToSpeech.QUEUE_ADD, null, "t" + System.nanoTime());
            });
        }

        @JavascriptInterface
        public void stopSpeaking() {
            runOnUiThread(() -> tts.stop());
        }

        @JavascriptInterface
        public void listen() {
            runOnUiThread(() -> {
                Intent i = new Intent(RecognizerIntent.ACTION_RECOGNIZE_SPEECH);
                i.putExtra(RecognizerIntent.EXTRA_LANGUAGE_MODEL, RecognizerIntent.LANGUAGE_MODEL_FREE_FORM);
                i.putExtra(RecognizerIntent.EXTRA_LANGUAGE, "es-AR");
                try {
                    startActivityForResult(i, LISTEN);
                } catch (ActivityNotFoundException e) {
                    Toast.makeText(MainActivity.this, "Este teléfono no tiene dictado por voz", Toast.LENGTH_LONG).show();
                    heard(null);
                }
            });
        }

        @JavascriptInterface
        public void print(String title) {
            runOnUiThread(() -> {
                PrintManager pm = (PrintManager) getSystemService(Context.PRINT_SERVICE);
                pm.print(title, web.createPrintDocumentAdapter(title), new PrintAttributes.Builder().build());
            });
        }

        @JavascriptInterface
        public void share(String text) {
            runOnUiThread(() -> {
                Intent i = new Intent(Intent.ACTION_SEND);
                i.setType("text/plain");
                i.putExtra(Intent.EXTRA_TEXT, text);
                open(Intent.createChooser(i, "Compartir"));
            });
        }
    }

    private void open(Intent i) {
        try {
            startActivity(i);
        } catch (ActivityNotFoundException e) {
            Toast.makeText(this, "No hay una app para abrir esto", Toast.LENGTH_LONG).show();
        }
    }

    private void heard(String text) {
        String arg = text == null ? "null" : JSONObject.quote(text);
        web.evaluateJavascript("window.androidHeard && window.androidHeard(" + arg + ")", null);
    }

    private void dropCameraFile() {
        if (cameraUri != null) getContentResolver().delete(cameraUri, null, null);
        cameraUri = null;
    }

    @Override
    protected void onActivityResult(int request, int result, Intent data) {
        super.onActivityResult(request, result, data);
        if (request == LISTEN) {
            java.util.ArrayList<String> r = result == RESULT_OK && data != null
                    ? data.getStringArrayListExtra(RecognizerIntent.EXTRA_RESULTS) : null;
            heard(r == null || r.isEmpty() ? null : r.get(0));
            return;
        }
        if (request != PICK && request != CAMERA) return;
        Uri[] files = null;
        if (request == CAMERA) {
            if (result == RESULT_OK && cameraUri != null) {
                files = new Uri[]{cameraUri};
                cameraUri = null;                // la foto queda en la galería del teléfono
            } else {
                dropCameraFile();
            }
        } else if (result == RESULT_OK && data != null) {
            ClipData c = data.getClipData();
            if (c != null) {
                files = new Uri[c.getItemCount()];
                for (int i = 0; i < files.length; i++) files[i] = c.getItemAt(i).getUri();
            } else if (data.getData() != null) {
                files = new Uri[]{data.getData()};
            }
        }
        if (fileCallback != null) fileCallback.onReceiveValue(files);
        fileCallback = null;
    }

    @Override
    public void onBackPressed() {
        if (web.canGoBack()) web.goBack();
        else super.onBackPressed();
    }

    @Override
    protected void onSaveInstanceState(Bundle out) {
        super.onSaveInstanceState(out);
        web.saveState(out);
    }

    @Override
    protected void onPause() {
        super.onPause();
        tts.stop();
        CookieManager.getInstance().flush();     // que el chico siga con la sesión abierta
    }

    @Override
    protected void onDestroy() {
        tts.shutdown();
        web.destroy();
        super.onDestroy();
    }
}
