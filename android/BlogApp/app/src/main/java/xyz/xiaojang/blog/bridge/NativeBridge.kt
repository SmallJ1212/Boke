package xyz.xiaojang.blog.bridge

import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import android.net.Uri
import android.util.Log
import android.webkit.WebView
import android.widget.Toast
import androidx.webkit.JavaScriptReplyProxy
import androidx.webkit.WebMessageCompat
import androidx.webkit.WebViewCompat
import androidx.webkit.WebViewFeature
import org.json.JSONObject
import xyz.xiaojang.blog.config.AppConfig

/**
 * 原生桥接 v1。
 *
 * 安全模型：
 *  1. 用 WebViewCompat.addWebMessageListener 注入，origin 白名单由系统保证 ——
 *     外部网页拿不到这个对象，不需要在方法里再判断调用者。
 *  2. 只接受主框架消息，且 sourceOrigin 必须等于站点 origin。
 *  3. 只暴露「无副作用、可回滚」的能力：复制、分享、打开外部链接、Toast、版本查询。
 *     任意 URL 加载 / 任意文件读写 / 任意 JS 执行 一律不提供。
 *
 * 页面侧用法：window.NativeBridge.postMessage(JSON.stringify({action:"ping"}))
 */
class NativeBridge(
    private val context: Context,
    private val webView: WebView,
    private val onShare: (title: String, text: String, url: String) -> Unit,
    private val onOpenExternalUrl: (Uri) -> Unit
) {

    fun attach(): Boolean {
        if (!WebViewFeature.isFeatureSupported(WebViewFeature.WEB_MESSAGE_LISTENER)) {
            Log.w(TAG, "当前 WebView 不支持 WebMessageListener，桥接降级为不可用")
            return false
        }

        WebViewCompat.addWebMessageListener(
            webView,
            AppConfig.BRIDGE_NAME,
            setOf(AppConfig.origin, "https://${AppConfig.host}"),
            object : WebViewCompat.WebMessageListener {
                override fun onPostMessage(
                    view: WebView,
                    message: WebMessageCompat,
                    sourceOrigin: Uri,
                    isMainFrame: Boolean,
                    replyProxy: JavaScriptReplyProxy
                ) {
                    if (!isMainFrame) return
                    if (!isSameOrigin(sourceOrigin)) return
                    handle(message.data.orEmpty(), replyProxy)
                }
            }
        )
        return true
    }

    private fun isSameOrigin(origin: Uri): Boolean {
        val port = if (origin.port > 0) ":${origin.port}" else ""
        return "${origin.scheme}://${origin.host}$port" == AppConfig.origin
    }

    private fun handle(raw: String, reply: JavaScriptReplyProxy) {
        val response = try {
            val request = JSONObject(raw)
            val action = request.optString("action")
            val payload = request.optJSONObject("payload") ?: JSONObject()

            when (action) {
                "ping", "appInfo" -> JSONObject()
                    .put("ok", true)
                    .put("bridge", AppConfig.BRIDGE_VERSION)
                    .put("appVersion", AppConfig.appVersion)

                "copy" -> {
                    copyToClipboard(payload.optString("text"))
                    JSONObject().put("ok", true)
                }

                "share" -> {
                    onShare(
                        payload.optString("title"),
                        payload.optString("text"),
                        payload.optString("url")
                    )
                    JSONObject().put("ok", true)
                }

                "openExternal" -> {
                    val url = payload.optString("url")
                    if (url.isBlank()) {
                        JSONObject().put("ok", false).put("error", "empty url")
                    } else {
                        onOpenExternalUrl(Uri.parse(url))
                        JSONObject().put("ok", true)
                    }
                }

                "toast" -> {
                    Toast.makeText(context, payload.optString("text"), Toast.LENGTH_SHORT).show()
                    JSONObject().put("ok", true)
                }

                else -> JSONObject().put("ok", false).put("error", "unknown action: $action")
            }
        } catch (e: Exception) {
            Log.w(TAG, "桥接消息处理失败", e)
            JSONObject().put("ok", false).put("error", "bad request")
        }

        try {
            reply.postMessage(response.toString())
        } catch (e: Exception) {
            Log.w(TAG, "桥接回包失败", e)
        }
    }

    private fun copyToClipboard(text: String) {
        if (text.isBlank()) return
        val manager = context.getSystemService(Context.CLIPBOARD_SERVICE) as ClipboardManager
        manager.setPrimaryClip(ClipData.newPlainText("blog", text))
    }

    private companion object {
        const val TAG = "NativeBridge"
    }
}
