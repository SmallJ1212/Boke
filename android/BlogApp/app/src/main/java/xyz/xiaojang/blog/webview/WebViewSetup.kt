package xyz.xiaojang.blog.webview

import android.annotation.SuppressLint
import android.webkit.CookieManager
import android.webkit.WebSettings
import android.webkit.WebView
import android.util.Log
import xyz.xiaojang.blog.config.AppConfig

/**
 * WebView 的统一配置。所有开关集中在这里，方便逐条对照第二阶段文档核验。
 *
 * variant 参数只用于真机排障（默认 "A"）：某些机型/WebView 版本上 `100vh` 会算成 0，
 * 需要用不同开关组合定位是哪一项引起的。发布版本永远走 "A"。
 */
object WebViewSetup {

    @SuppressLint("SetJavaScriptEnabled")
    fun apply(webView: WebView, variant: String = "A") {
        val settings = webView.settings

        settings.javaScriptEnabled = true
        settings.domStorageEnabled = true
        settings.databaseEnabled = true

        settings.loadsImagesAutomatically = true
        settings.blockNetworkImage = false

        // 站点是按移动端媒体查询做的响应式布局，用设备宽度当 CSS 视口。
        settings.useWideViewPort = variant != "B" && variant != "E"
        settings.loadWithOverviewMode = variant == "C" || variant == "E"

        // 允许双指缩放（站点原本用 user-scalable=0 禁掉了，mu-plugin 已放开）。
        if (variant != "D") {
            settings.setSupportZoom(true)
            settings.builtInZoomControls = true
            settings.displayZoomControls = false
        }

        // 页面内容优先走缓存协商，静态资源交给 HTTP 头控制。
        settings.cacheMode = WebSettings.LOAD_DEFAULT

        settings.mediaPlaybackRequiresUserGesture = true
        settings.mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW

        // 让服务端能识别「这是客户端」；不影响 UA 里的 Chromium 版本。
        settings.userAgentString = settings.userAgentString + AppConfig.userAgentSuffix

        if (variant != "F") {
            webView.isVerticalScrollBarEnabled = true
            webView.isHorizontalScrollBarEnabled = false
            webView.overScrollMode = WebView.OVER_SCROLL_NEVER
        }

        CookieManager.getInstance().apply {
            setAcceptCookie(true)
            setAcceptThirdPartyCookies(webView, false)
        }

        Log.i("WebViewSetup", "applied variant=$variant wideViewport=${settings.useWideViewPort} overview=${settings.loadWithOverviewMode}")
    }
}
