package xyz.xiaojang.blog.webview

import android.webkit.WebView
import androidx.webkit.WebViewCompat
import androidx.webkit.WebViewFeature
import xyz.xiaojang.blog.config.AppConfig

/**
 * 客户端专属的样式注入（不影响浏览器访问站点）。
 *
 * 目前只有一条：移动端菜单。
 * 主题用 `max-height: 100vh` 展开菜单，在 vh 异常的设备上 max-height 恒为 0，
 * 表现就是「点三条杠没反应」。这里改成 display 切换 + 固定定位，不依赖 vh。
 */
object InjectedCss {

    fun install(webView: WebView) {
        if (!WebViewFeature.isFeatureSupported(WebViewFeature.DOCUMENT_START_SCRIPT)) return
        WebViewCompat.addDocumentStartJavaScript(webView, SCRIPT, setOf(AppConfig.origin))
    }

    private const val CSS = """
@media (max-width:820px){
  .mobile-nav{display:none!important;background:#12151a!important}
  .mobile-nav.open{
    display:flex!important;position:fixed!important;
    top:50px!important;left:0!important;right:0!important;bottom:0!important;
    max-height:none!important;overflow-y:auto!important;-webkit-overflow-scrolling:touch;
    background:#12151a!important;z-index:9999!important;
    padding-bottom:env(safe-area-inset-bottom,0px)
  }
}
"""

    private val SCRIPT = """
(function () {
  function apply() {
    var s = document.getElementById('xj-app-css');
    if (!s) {
      s = document.createElement('style');
      s.id = 'xj-app-css';
      (document.head || document.documentElement).appendChild(s);
    }
    s.textContent = ${jsString(CSS)};
  }
  apply();
  document.addEventListener('DOMContentLoaded', apply);
})();
"""

    private fun jsString(value: String): String {
        val escaped = value
            .replace("\\", "\\\\")
            .replace("\"", "\\\"")
            .replace("\n", "\\n")
            .replace("\r", "")
        return "\"" + escaped + "\""
    }
}
