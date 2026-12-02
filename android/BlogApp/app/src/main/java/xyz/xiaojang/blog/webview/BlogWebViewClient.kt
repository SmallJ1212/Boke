package xyz.xiaojang.blog.webview

import android.graphics.Bitmap
import android.net.Uri
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebResourceResponse
import android.webkit.WebView
import android.webkit.WebViewClient
import xyz.xiaojang.blog.config.AppConfig
import java.io.ByteArrayInputStream

/**
 * 站内链接留在 WebView，站外链接交给 Custom Tabs，其余协议一律拦下。
 *
 * 另外顺手挡掉几个已知不可达的境外资源域：mu-plugin 已经在 HTML 里换掉了它们，
 * 这里做第二道保险，避免主题后续升级又把地址写回来。
 */
class BlogWebViewClient(
    private val onPageStarted: () -> Unit,
    private val onMainFrameError: () -> Unit,
    private val onExternalUrl: (Uri) -> Unit,
    private val onPageFinished: (String) -> Unit = {},
    private val onComposeRequest: (String) -> Boolean = { false }
) : WebViewClient() {

    override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean {
        val url = request.url
        val scheme = url.scheme?.lowercase().orEmpty()

        // 子框架的导航一律放行：编辑器画布、评论框等都是 iframe，
        // 其中 Gutenberg 用的是 blob: URL。之前这里对非 http(s) 一律拦截，
        // 结果把 blob: 画布也拦掉了，表现出来就像「WebView 不加载 blob iframe」。
        if (!request.isForMainFrame) {
            return false
        }

        if (scheme == "http" || scheme == "https") {
            if (url.host == AppConfig.host) {
                // 站点的「写文章」入口指向 Gutenberg；在 App 里换成原生记事本编辑页
                if (onComposeRequest(url.toString())) {
                    return true
                }
                return false // 站内：交给 WebView
            }
            onExternalUrl(url)
            return true
        }

        // 主框架的 tel: / mailto: / intent: 等一律不处理
        return true
    }

    override fun onPageStarted(view: WebView, url: String?, favicon: Bitmap?) {
        onPageStarted()
    }

    override fun onPageFinished(view: WebView, url: String?) {
        if (url != null) onPageFinished(url)
    }

    override fun onReceivedError(
        view: WebView,
        request: WebResourceRequest,
        error: WebResourceError
    ) {
        if (request.isForMainFrame) {
            onMainFrameError()
        }
    }

    override fun shouldInterceptRequest(
        view: WebView,
        request: WebResourceRequest
    ): WebResourceResponse? {
        val host = request.url.host ?: return null
        if (host !in BLOCKED_HOSTS) return null
        // 回一张合法的 1x1 透明 PNG，而不是 204/空体：
        // 主题里有「图片加载完再定高度」的逻辑，空响应会走到 error 分支，可能让布局卡住。
        return WebResourceResponse(
            "image/png",
            null,
            200,
            "OK",
            mapOf("Cache-Control" to "max-age=86400"),
            ByteArrayInputStream(BLANK_PNG)
        )
    }

    private companion object {
        val BLOCKED_HOSTS = setOf(
            "api.fuukei.org",
            "www.dmoe.cc",
            "s.nmxc.ltd",
            "fonts.googleapis.com",
            "fonts.gstatic.com"
        )

        /** 1x1 透明 PNG。 */
        val BLANK_PNG: ByteArray = byteArrayOf(
            0x89.toByte(), 0x50, 0x4E, 0x47, 0x0D, 0x0A, 0x1A, 0x0A,
            0x00, 0x00, 0x00, 0x0D, 0x49, 0x48, 0x44, 0x52,
            0x00, 0x00, 0x00, 0x01, 0x00, 0x00, 0x00, 0x01,
            0x08, 0x06, 0x00, 0x00, 0x00, 0x1F, 0x15, 0xC4.toByte(), 0x89.toByte(),
            0x00, 0x00, 0x00, 0x0A, 0x49, 0x44, 0x41, 0x54,
            0x78.toByte(), 0x9C.toByte(), 0x63, 0x00, 0x01, 0x00, 0x00, 0x05, 0x00, 0x01,
            0x0D, 0x0A, 0x2D, 0xB4.toByte(), 0x00, 0x00, 0x00, 0x00, 0x49, 0x45, 0x4E, 0x44,
            0xAE.toByte(), 0x42, 0x60, 0x82.toByte()
        )
    }
}
