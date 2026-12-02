package xyz.xiaojang.blog.webview

import android.os.Handler
import android.os.Looper
import android.webkit.WebView
import org.json.JSONObject
import org.json.JSONTokener

/**
 * 借 WebView 的会话去调 WordPress REST。
 *
 * 为什么不直接用 OkHttp：登录态是 HttpOnly Cookie，存在 WebView 的 cookie store 里，
 * 原生 HTTP 栈要自己把 Cookie 抠出来再拼头，容易和 WebView 状态不一致。
 * 而 WebView 本身就在站点域内，`fetch` 自带 Cookie，再取一个 REST nonce 就能写。
 */
class WebViewApi(private val webView: WebView) {

    private val handler = Handler(Looper.getMainLooper())

    fun call(
        method: String,
        path: String,
        payload: JSONObject?,
        onResult: (status: Int, body: String) -> Unit
    ) {
        val payloadJs = payload?.toString() ?: "null"
        val js = """
            (function(){
              if (!window.__xjApiCall) {
                window.__xjApiCall = async function(method, path, payload){
                  var nr = await fetch('/wp-admin/admin-ajax.php?action=rest-nonce', {credentials:'same-origin'});
                  var nonce = (await nr.text()).trim();
                  var opt = {method: method, credentials:'same-origin', headers: {'X-WP-Nonce': nonce}};
                  if (payload) { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(payload); }
                  var r = await fetch(path, opt);
                  var text = await r.text();
                  return JSON.stringify({status: r.status, body: text.length > 8000 ? text.slice(0, 8000) : text});
                };
              }
              window.__xjApiResult = null;
              window.__xjApiCall(${quote(method)}, ${quote(path)}, $payloadJs)
                .then(function(s){ window.__xjApiResult = s; })
                .catch(function(e){ window.__xjApiResult = JSON.stringify({status:-1, body:String(e)}); });
            })();
        """.trimIndent()

        webView.evaluateJavascript(js, null)
        poll(0, onResult)
    }

    private fun poll(attempt: Int, onResult: (Int, String) -> Unit) {
        if (attempt > 75) {
            onResult(-1, "timeout")
            return
        }
        handler.postDelayed({
            webView.evaluateJavascript("window.__xjApiResult") { value ->
                val raw = value?.trim()
                if (raw.isNullOrEmpty() || raw == "null") {
                    poll(attempt + 1, onResult)
                    return@evaluateJavascript
                }
                try {
                    val unpacked = if (raw.startsWith("\"")) JSONTokener(raw).nextValue().toString() else raw
                    val obj = JSONObject(unpacked)
                    onResult(obj.optInt("status", -1), obj.optString("body", ""))
                } catch (e: Exception) {
                    onResult(-1, "parse: ${e.message}")
                }
            }
        }, 200)
    }

    /** 取一个 REST nonce（给原生上传图片用）。 */
    fun nonce(onResult: (String) -> Unit) {
        val js = """
            (function(){
              window.__xjNonce = null;
              fetch('/wp-admin/admin-ajax.php?action=rest-nonce', {credentials:'same-origin'})
                .then(function(r){ return r.text(); })
                .then(function(t){ window.__xjNonce = t.trim(); })
                .catch(function(){ window.__xjNonce = ''; });
            })();
        """.trimIndent()
        webView.evaluateJavascript(js, null)
        pollNonce(0, onResult)
    }

    private fun pollNonce(attempt: Int, onResult: (String) -> Unit) {
        if (attempt > 50) {
            onResult("")
            return
        }
        handler.postDelayed({
            webView.evaluateJavascript("window.__xjNonce") { value ->
                val raw = value?.trim()
                if (raw.isNullOrEmpty() || raw == "null") {
                    pollNonce(attempt + 1, onResult)
                } else {
                    val text = if (raw.startsWith("\"")) {
                        runCatching { JSONTokener(raw).nextValue().toString() }.getOrDefault("")
                    } else raw
                    onResult(text)
                }
            }
        }, 200)
    }

    private fun quote(s: String): String = "\"" + s.replace("\\", "\\\\").replace("\"", "\\\"") + "\""
}
