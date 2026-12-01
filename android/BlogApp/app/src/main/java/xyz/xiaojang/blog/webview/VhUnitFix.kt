package xyz.xiaojang.blog.webview

import android.webkit.WebView
import android.util.Log
import androidx.webkit.WebViewCompat
import androidx.webkit.WebViewFeature
import xyz.xiaojang.blog.config.AppConfig

/**
 * 视口单位兜底。
 *
 * 现象：真机（OPPO PEQM00 / Android 13 / System WebView 153.0.8010.36）上，
 * `100vh` / `100svh` / `100dvh` 全部被解析成 0px，而 `100vw` 正常。
 * 站点首页大图用 `height:100vh`，于是在客户端里塌成 0 高——同页面在桌面浏览器里是正常的。
 * 这不是站点的问题，也不是 WebView 设置能修好的（已逐项试过 useWideViewPort /
 * loadWithOverviewMode / zoom / overScroll）。
 *
 * 处理：在文档开始时注入一段脚本，把样式表与内联样式里的 vh 换算成 px，
 * 并在 resize 时重算。只影响这个客户端，浏览器访问站点不受影响。
 */
object VhUnitFix {

    private const val TAG = "VhUnitFix"

    fun install(webView: WebView) {
        if (!WebViewFeature.isFeatureSupported(WebViewFeature.DOCUMENT_START_SCRIPT)) {
            Log.w(TAG, "当前 WebView 不支持 docstart 脚本，vh 兜底不可用")
            return
        }
        WebViewCompat.addDocumentStartJavaScript(webView, SCRIPT, setOf(AppConfig.origin))
    }

    private val SCRIPT = """
(function () {
  if (window.__xjVhFix) { return; }
  window.__xjVhFix = 1;
  // 只处理顶层文档：编辑器画布、评论区等 iframe 有自己的坐标系，
  // 而且不希望在子框架里做任何改写。
  if (window.top !== window.self) { return; }

  function viewportH() {
    return window.innerHeight || document.documentElement.clientHeight || 0;
  }

  function toPx(value, h) {
    return value.replace(/([0-9]*\.?[0-9]+)vh/g, function (_m, n) {
      return (parseFloat(n) * h / 100) + 'px';
    });
  }

  function fixStyle(style, h) {
    if (!style) { return; }
    for (var i = 0; i < style.length; i++) {
      var prop = style[i];
      var value = style.getPropertyValue(prop);
      if (value && value.indexOf('vh') > -1) {
        style.setProperty(prop, toPx(value, h), style.getPropertyPriority(prop));
      }
    }
  }

  function walk(rules, h) {
    for (var i = 0; i < rules.length; i++) {
      var rule = rules[i];
      if (rule.cssRules && rule.conditionText !== undefined) {
        walk(rule.cssRules, h);
        continue;
      }
      if (rule.style) { fixStyle(rule.style, h); }
    }
  }

  function run() {
    var h = viewportH();
    if (!h) { return; }
    var sheets = document.styleSheets;
    for (var s = 0; s < sheets.length; s++) {
      var rules = null;
      try { rules = sheets[s].cssRules; } catch (e) { rules = null; }
      if (rules) { walk(rules, h); }
    }
    var styled = document.querySelectorAll('[style*="vh"]');
    for (var e = 0; e < styled.length; e++) { fixStyle(styled[e].style, h); }
  }

  function safeRun() { try { run(); } catch (e) {} }

  document.addEventListener('DOMContentLoaded', safeRun);
  window.addEventListener('load', function () {
    safeRun();
    setTimeout(safeRun, 300);
    setTimeout(safeRun, 1200);
  });
  window.addEventListener('resize', safeRun);
  setTimeout(safeRun, 500);
})();
""".trimIndent()
}
