package xyz.xiaojang.blog

import android.annotation.SuppressLint
import android.content.Intent
import android.net.Uri
import android.os.Bundle
import android.webkit.CookieManager
import android.webkit.ValueCallback
import android.webkit.WebView
import androidx.activity.ComponentActivity
import androidx.activity.OnBackPressedCallback
import androidx.activity.compose.setContent
import androidx.activity.result.contract.ActivityResultContracts
import androidx.browser.customtabs.CustomTabsIntent
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.core.view.doOnLayout
import xyz.xiaojang.blog.bridge.NativeBridge
import xyz.xiaojang.blog.config.AppConfig
import xyz.xiaojang.blog.media.FileChooser
import xyz.xiaojang.blog.storage.Downloader
import xyz.xiaojang.blog.ui.BlogScreen
import xyz.xiaojang.blog.ui.theme.BlogTheme
import xyz.xiaojang.blog.webview.BlogChromeClient
import xyz.xiaojang.blog.webview.BlogWebViewClient
import xyz.xiaojang.blog.webview.VhUnitFix
import xyz.xiaojang.blog.webview.WebViewSetup

class MainActivity : ComponentActivity() {

    private lateinit var webView: WebView

    private var loadProgress by mutableIntStateOf(-1)
    private var hasError by mutableStateOf(false)

    private var pendingFileCallback: ValueCallback<Array<Uri>>? = null

    private val filePicker =
        registerForActivityResult(ActivityResultContracts.StartActivityForResult()) { result ->
            val callback = pendingFileCallback
            pendingFileCallback = null
            if (callback == null) return@registerForActivityResult

            val uris = when {
                result.resultCode != RESULT_OK -> null
                result.data?.clipData != null -> {
                    val clip = result.data!!.clipData!!
                    Array(clip.itemCount) { clip.getItemAt(it).uri }
                }
                result.data?.data != null -> arrayOf(result.data!!.data!!)
                else -> null
            }
            callback.onReceiveValue(uris)
        }

    @SuppressLint("SetJavaScriptEnabled")
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)

        // 不铺满状态栏：站点的顶部导航在页面最上方，铺到状态栏下面会被时间/图标压住。
        androidx.core.view.WindowCompat.setDecorFitsSystemWindows(window, true)

        webView = WebView(this).apply {
            // 排障用：adb shell am start -n xyz.xiaojang.blog/.MainActivity --es cfg B
            WebViewSetup.apply(this, intent?.getStringExtra("cfg") ?: "A")
        }

        webView.webViewClient = BlogWebViewClient(
            onPageStarted = {
                hasError = false
            },
            onMainFrameError = {
                hasError = true
                loadProgress = -1
            },
            onExternalUrl = { uri -> openExternal(uri) },
            onPageFinished = { url ->
                // 每次页面结束都把 Cookie 落盘：WebView 默认是内存 + 异步刷盘，
                // 进程被系统杀掉（或 force-stop）时来不及写，登录态就丢了。
                CookieManager.getInstance().flush()

                // WordPress 默认不勾「记住我」时下发的是会话 Cookie，进程被杀就掉登录。
                // 个人设备上默认勾选，换取「打开就在登录状态」。
                //
                // 另外：WP 用 ::before + SVG data URI 画勾，这台机器的 WebView 渲染不出来，
                // 表现为「点了没反应」。这里换回原生 checkbox，勾选状态肉眼可见。
                if (url.contains("wp-login.php")) {
                    webView.evaluateJavascript(
                        "(function(){" +
                            "var c=document.getElementById('rememberme');if(!c){return;}" +
                            "c.checked=true;" +
                            "c.style.webkitAppearance='checkbox';c.style.appearance='checkbox';" +
                            "c.style.width='22px';c.style.height='22px';c.style.minWidth='22px';" +
                            "})()",
                        null
                    )
                }
            }
        )

        webView.webChromeClient = BlogChromeClient(
            onProgress = { value -> loadProgress = value },
            onFileChooser = { callback, params -> showFileChooser(callback, params) }
        )

        webView.setDownloadListener { url, userAgent, contentDisposition, mimeType, _ ->
            Downloader.start(this, url, userAgent, contentDisposition, mimeType)
        }

        VhUnitFix.install(webView)

        NativeBridge(
            context = this,
            webView = webView,
            onShare = { title, text, url -> share(title, text, url) },
            onOpenExternalUrl = { uri -> openExternal(uri) }
        ).attach()

        setContent {
            BlogTheme {
                BlogScreen(
                    webView = webView,
                    progress = loadProgress,
                    hasError = hasError,
                    onRetry = {
                        hasError = false
                        webView.reload()
                    }
                )
            }
        }

        // 关键：必须等 WebView 真正完成一次布局再加载页面。
        // 主题会按 window.innerHeight 决定首页大图的高度；在没有尺寸时初始化，
        // 会算出错误的布局（首页大图塌成 0 高），而且之后不会自我纠正。
        webView.doOnLayout {
            android.util.Log.i("MainActivity", "first layout ${webView.width}x${webView.height}, loading")
            if (savedInstanceState != null) {
                webView.restoreState(savedInstanceState)
            } else {
                webView.loadUrl(AppConfig.startUrl)
            }
        }

        onBackPressedDispatcher.addCallback(
            this,
            object : OnBackPressedCallback(true) {
                override fun handleOnBackPressed() {
                    if (webView.canGoBack()) {
                        webView.goBack()
                        return
                    }
                    // 主题用 PJAX 切页，站内跳转有时不会在 WebView 里留下可回退的历史。
                    // 这种情况下「返回」不能直接退出 App，先回到首页。
                    val uri = webView.url?.let { Uri.parse(it) }
                    val atHome = uri != null &&
                        uri.host == AppConfig.host &&
                        (uri.path.isNullOrEmpty() || uri.path == "/") &&
                        uri.query.isNullOrEmpty()
                    if (!atHome) {
                        webView.loadUrl(AppConfig.startUrl)
                        return
                    }
                    finish()
                }
            }
        )
    }

    private fun showFileChooser(
        callback: ValueCallback<Array<Uri>>,
        params: android.webkit.WebChromeClient.FileChooserParams?
    ) {
        pendingFileCallback?.onReceiveValue(null)
        pendingFileCallback = callback
        try {
            filePicker.launch(Intent.createChooser(FileChooser.buildIntent(params), "选择文件"))
        } catch (e: Exception) {
            pendingFileCallback = null
            callback.onReceiveValue(null)
        }
    }

    private fun openExternal(uri: Uri) {
        try {
            CustomTabsIntent.Builder()
                .setShowTitle(true)
                .build()
                .launchUrl(this, uri)
        } catch (e: Exception) {
            try {
                startActivity(Intent(Intent.ACTION_VIEW, uri))
            } catch (_: Exception) {
                // 没有可用浏览器：静默忽略，不影响站内浏览。
            }
        }
    }

    private fun share(title: String, text: String, url: String) {
        val body = listOf(title, text, url).filter { it.isNotBlank() }.joinToString("\n")
        val intent = Intent(Intent.ACTION_SEND).apply {
            type = "text/plain"
            putExtra(Intent.EXTRA_SUBJECT, title)
            putExtra(Intent.EXTRA_TEXT, body)
        }
        startActivity(Intent.createChooser(intent, "分享到"))
    }

    override fun onSaveInstanceState(outState: Bundle) {
        super.onSaveInstanceState(outState)
        webView.saveState(outState)
    }

    override fun onPause() {
        webView.onPause()
        super.onPause()
    }

    override fun onResume() {
        super.onResume()
        webView.onResume()
    }

    override fun onStop() {
        // 登录态必须落盘，否则冷启动会掉登录。
        CookieManager.getInstance().flush()
        super.onStop()
    }

    override fun onDestroy() {
        webView.destroy()
        super.onDestroy()
    }
}
