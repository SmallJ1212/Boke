package xyz.xiaojang.blog

import android.annotation.SuppressLint
import android.content.Intent
import android.net.Uri
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.webkit.CookieManager
import android.webkit.ValueCallback
import android.webkit.WebView
import android.widget.Toast
import androidx.activity.ComponentActivity
import androidx.activity.OnBackPressedCallback
import androidx.activity.compose.setContent
import androidx.activity.result.contract.ActivityResultContracts
import androidx.browser.customtabs.CustomTabsIntent
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.core.view.doOnLayout
import org.json.JSONObject
import xyz.xiaojang.blog.bridge.NativeBridge
import xyz.xiaojang.blog.config.AppConfig
import xyz.xiaojang.blog.media.FileChooser
import xyz.xiaojang.blog.media.PhotoUploader
import xyz.xiaojang.blog.storage.Downloader
import xyz.xiaojang.blog.ui.BlogScreen
import xyz.xiaojang.blog.ui.ComposerImage
import xyz.xiaojang.blog.ui.ComposerScreen
import xyz.xiaojang.blog.ui.theme.BlogTheme
import xyz.xiaojang.blog.webview.BlogChromeClient
import xyz.xiaojang.blog.webview.InjectedCss
import xyz.xiaojang.blog.webview.BlogWebViewClient
import xyz.xiaojang.blog.webview.VhUnitFix
import xyz.xiaojang.blog.webview.WebViewApi
import xyz.xiaojang.blog.webview.WebViewSetup

class MainActivity : ComponentActivity() {

    private lateinit var webView: WebView

    private var loadProgress by mutableIntStateOf(-1)
    private var hasError by mutableStateOf(false)

    private var pendingFileCallback: ValueCallback<Array<Uri>>? = null

    // 记事本式编辑页
    private var showComposer by mutableStateOf(false)
    private var draftTitle by mutableStateOf("")
    private var draftBody by mutableStateOf("")
    private var composerBusy by mutableStateOf(false)
    private var composerMessage by mutableStateOf<String?>(null)
    private var composerImages by mutableStateOf<List<ComposerImage>>(emptyList())
    private var categories by mutableStateOf<List<Pair<Int, String>>>(emptyList())
    private var selectedCategoryId by mutableStateOf<Int?>(null)
    private var creatingCategory by mutableStateOf(false)
    private var editingPostId by mutableStateOf<Int?>(null)
    private var originalTitle by mutableStateOf("")
    private var originalBody by mutableStateOf("")
    private var keptImages by mutableStateOf<List<String>>(emptyList())

    private val saveHandler = Handler(Looper.getMainLooper())
    private var pendingSave: Runnable? = null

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

    private val imagePicker =
        registerForActivityResult(ActivityResultContracts.StartActivityForResult()) { result ->
            if (result.resultCode != RESULT_OK) return@registerForActivityResult
            val data = result.data ?: return@registerForActivityResult
            val uris = mutableListOf<Uri>()
            data.clipData?.let { clip ->
                for (i in 0 until clip.itemCount) uris.add(clip.getItemAt(i).uri)
            }
            if (uris.isEmpty() && data.data != null) uris.add(data.data!!)
            if (uris.isNotEmpty()) addImages(uris)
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
                if (showComposer && categories.isEmpty()) {
                    loadCategories()
                }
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
            },
            // 站点的「写文章」指向 Gutenberg，在 App 里换成记事本编辑页
            onComposeRequest = { url -> handleComposeUrl(url) }
        )

        webView.webChromeClient = BlogChromeClient(
            onProgress = { value -> loadProgress = value },
            onFileChooser = { callback, params -> showFileChooser(callback, params) },
            onJsPrompt = { message, defaultValue, result -> showPromptDialog(message, defaultValue, result) }
        )

        webView.setDownloadListener { url, userAgent, contentDisposition, mimeType, _ ->
            Downloader.start(this, url, userAgent, contentDisposition, mimeType)
        }

        VhUnitFix.install(webView)
        InjectedCss.install(webView)

        NativeBridge(
            context = this,
            webView = webView,
            onShare = { title, text, url -> share(title, text, url) },
            onOpenExternalUrl = { uri -> openExternal(uri) }
        ).attach()

        // 调试入口：adb shell am start -n xyz.xiaojang.blog/.MainActivity --ez composer true
        if (intent?.getBooleanExtra("composer", false) == true) {
            openComposer()
        }

        setContent {
            BlogTheme {
                Box(modifier = Modifier.fillMaxSize()) {
                    BlogScreen(
                        webView = webView,
                        progress = loadProgress,
                        hasError = hasError,
                        onRetry = {
                            hasError = false
                            webView.reload()
                        }
                    )

                    if (showComposer) {
                        ComposerScreen(
                            title = draftTitle,
                            body = draftBody,
                            busy = composerBusy,
                            message = composerMessage,
                            images = composerImages,
                            editing = editingPostId != null,
                            categories = categories,
                            selectedCategoryId = selectedCategoryId,
                            creatingCategory = creatingCategory,
                            onSelectCategory = { id ->
                                selectedCategoryId = id
                                getSharedPreferences("composer", MODE_PRIVATE).edit()
                                    .putInt("category", id).apply()
                            },
                            onCreateCategory = { name -> createCategory(name) },
                            onTitleChange = {
                                draftTitle = it
                                schedulePersist()
                            },
                            onBodyChange = {
                                draftBody = it
                                schedulePersist()
                            },
                            onAddImages = { pickImages() },
                            onRemoveImage = { id -> removeImage(id) },
                            onClose = { closeComposer() },
                            onSaveDraft = { if (editingPostId != null) closeComposer() else submit("draft") },
                            onPublish = { if (editingPostId != null) submitEdit() else submit("publish") }
                        )
                    }
                }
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
                    if (showComposer) {
                        closeComposer()
                        return
                    }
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

    // ---------- 记事本编辑页 ----------

    private fun handleComposeUrl(url: String): Boolean {
        val uri = Uri.parse(url)
        val path = uri.path.orEmpty()
        if (path.endsWith("/wp-admin/post-new.php")) {
            openComposer()
            return true
        }
        // 前台「编辑」按钮 → 也走记事本编辑页
        if (path.endsWith("/wp-admin/post.php") || path.endsWith("/wp-admin/post.php")) {
            val action = uri.getQueryParameter("action")
            val id = uri.getQueryParameter("post")?.toIntOrNull()
            if (id != null && (action == null || action == "edit")) {
                openComposerForEdit(id)
                return true
            }
        }
        return false
    }

    private fun openComposerForEdit(postId: Int) {
        showComposer = true
        composerMessage = "正在读取文章…"
        editingPostId = postId
        categories = emptyList()
        selectedCategoryId = null
        composerImages = emptyList()
        keptImages = emptyList()
        WebViewApi(webView).call("GET", "/wp-json/wp/v2/posts/$postId?context=edit", null) { code, body ->
            if (code != 200) {
                composerMessage = "读取失败（$code），可以直接去后台编辑"
                return@call
            }
            runCatching {
                val o = JSONObject(body)
                draftTitle = o.getJSONObject("title").optString("raw")
                val html = o.getJSONObject("content").optString("raw")
                originalTitle = draftTitle
                originalBody = htmlToText(html)
                draftBody = originalBody
                keptImages = extractImages(html)
                composerImages = keptImages.map { url ->
                    ComposerImage(
                        id = url,
                        uri = Uri.parse(url),
                        status = "done",
                        remoteUrl = url
                    )
                }
                val ids = o.optJSONArray("categories")
                if (ids != null && ids.length() > 0) selectedCategoryId = ids.getInt(0)
                composerMessage = if (keptImages.isNotEmpty())
                    "原有 ${keptImages.size} 张图片，点 × 可以删；不动就不会改正文"
                else null
            }.onFailure { composerMessage = "解析失败：${it.message}" }
            loadCategories()
        }
    }

    /** 把已保存的 HTML 还原成纯文本，用于编辑。 */
    private fun htmlToText(html: String): String {
        var s = html.replace("\r", "")
        s = s.replace(Regex("(?i)<br\\s*/?>"), "\n")
        s = s.replace(Regex("(?i)</p>"), "\n\n")
        s = s.replace(Regex("(?i)<figure[^>]*>.*?</figure>"), "")
        s = s.replace(Regex("(?i)<img[^>]*>"), "")
        s = s.replace(Regex("<[^>]+>"), "")
        s = s.replace("&nbsp;", " ")
            .replace("&amp;", "&")
            .replace("&lt;", "<")
            .replace("&gt;", ">")
            .replace("&quot;", "\"")
            .replace("&#39;", "'")
        return s.replace(Regex("\n{3,}"), "\n\n").trim()
    }

    private fun extractImages(html: String): List<String> =
        Regex("(?i)<img[^>]+src=[\"']([^\"']+)[\"']").findAll(html)
            .map { it.groupValues[1] }
            .filter { it.startsWith("http") }
            .toList()

    private fun openComposer() {
        val prefs = getSharedPreferences("composer", MODE_PRIVATE)
        draftTitle = prefs.getString("title", "").orEmpty()
        draftBody = prefs.getString("body", "").orEmpty()
        composerMessage = null
        composerImages = emptyList()
        editingPostId = null
        originalTitle = ""
        originalBody = ""
        keptImages = emptyList()
        selectedCategoryId = getSharedPreferences("composer", MODE_PRIVATE)
            .getInt("category", 0).takeIf { it > 0 }
        showComposer = true
        loadCategories()
    }

    private var categoryRetry = 0

    private fun loadCategories() {
        WebViewApi(webView).call("GET", "/wp-json/wp/v2/categories?per_page=100&hide_empty=false&orderby=name&order=asc", null) { code, body ->
            if (code != 200 || body.length < 3) {
                // 编辑页可能在网页还没加载完就打开了，此时 fetch 没有可用 origin。
                if (categoryRetry < 3) {
                    categoryRetry++
                    android.os.Handler(android.os.Looper.getMainLooper()).postDelayed({ loadCategories() }, 1500)
                }
                return@call
            }
            categoryRetry = 0
            runCatching {
                val arr = org.json.JSONArray(body)
                val list = mutableListOf<Pair<Int, String>>()
                for (i in 0 until arr.length()) {
                    val o = arr.getJSONObject(i)
                    list.add(o.optInt("id") to o.optString("name"))
                }
                categories = list
                if (list.isEmpty() && categoryRetry < 3) {
                    categoryRetry++
                    android.os.Handler(android.os.Looper.getMainLooper()).postDelayed({ loadCategories() }, 1500)
                }
                if (selectedCategoryId == null && list.isNotEmpty()) {
                    selectedCategoryId = list.first().first
                }
            }
        }
    }

    private fun createCategory(name: String) {
        if (creatingCategory) return
        creatingCategory = true
        val payload = JSONObject().apply { put("name", name) }
        WebViewApi(webView).call("POST", "/wp-json/wp/v2/categories", payload) { code, body ->
            creatingCategory = false
            when {
                code == 200 || code == 201 -> {
                    val o = runCatching { JSONObject(body) }.getOrNull()
                    if (o != null) {
                        val id = o.optInt("id")
                        categories = categories + (id to o.optString("name"))
                        selectedCategoryId = id
                        getSharedPreferences("composer", MODE_PRIVATE).edit()
                            .putInt("category", id).apply()
                        Toast.makeText(this, "已新建分类：${o.optString("name")}", Toast.LENGTH_SHORT).show()
                    }
                }
                code == 401 || code == 403 -> {
                    composerMessage = "当前账号没有新建分类的权限（作者角色不行，需管理员）"
                    Toast.makeText(this, composerMessage, Toast.LENGTH_LONG).show()
                }
                else ->
                    composerMessage = "新建分类失败（$code）${body.take(100)}"
            }
        }
    }

    private fun closeComposer() {
        flushDraft()
        showComposer = false
        composerMessage = null
    }

    /** 每次输入后 500ms 落盘，杀进程也不丢。 */
    private fun schedulePersist() {
        pendingSave?.let { saveHandler.removeCallbacks(it) }
        val runnable = Runnable { flushDraft() }
        pendingSave = runnable
        saveHandler.postDelayed(runnable, 500)
    }

    private fun flushDraft() {
        getSharedPreferences("composer", MODE_PRIVATE).edit()
            .putString("title", draftTitle)
            .putString("body", draftBody)
            .apply()
    }

    // ---------- 图片 ----------

    private fun pickImages() {
        val intent = Intent(Intent.ACTION_GET_CONTENT).apply {
            type = "image/*"
            addCategory(Intent.CATEGORY_OPENABLE)
            putExtra(Intent.EXTRA_ALLOW_MULTIPLE, true)
        }
        try {
            imagePicker.launch(Intent.createChooser(intent, "选择图片"))
        } catch (e: Exception) {
            composerMessage = "打不开相册：${e.message}"
        }
    }

    private fun addImages(uris: List<Uri>) {
        val added = uris.map { uri ->
            ComposerImage(id = java.util.UUID.randomUUID().toString(), uri = uri, status = "pending")
        }
        composerImages = composerImages + added
        uploadNext()
    }

    private fun removeImage(id: String) {
        composerImages = composerImages.filterNot { it.id == id }
    }

    /** 顺序上传：一次一张，避免手机网络下并发把相册里的图同时压上来。 */
    private fun uploadNext() {
        val next = composerImages.firstOrNull { it.status == "pending" } ?: return
        composerImages = composerImages.map {
            if (it.id == next.id) it.copy(status = "uploading") else it
        }
        WebViewApi(webView).nonce { nonce ->
            if (nonce.isBlank()) {
                composerImages = composerImages.map {
                    if (it.id == next.id) it.copy(status = "failed", note = "登录已过期") else it
                }
                composerMessage = "图片上传失败：登录已过期"
                return@nonce
            }
            PhotoUploader.upload(this, next.uri, nonce) { uploaded, error ->
                composerImages = composerImages.map {
                    if (it.id == next.id) {
                        if (uploaded != null) it.copy(status = "done", remoteUrl = uploaded.url)
                        else it.copy(status = "failed", note = error.orEmpty())
                    } else it
                }
                if (uploaded == null && error != null) {
                    composerMessage = "图片上传失败：$error"
                }
                uploadNext()
            }
        }
    }

    private fun submit(status: String) {
        if (composerBusy) return
        if (draftTitle.isBlank()) {
            composerMessage = "先写个标题"
            return
        }
        if (draftBody.isBlank() && composerImages.isEmpty()) {
            composerMessage = "正文还是空的"
            return
        }
        if (composerImages.any { it.status != "done" }) {
            composerMessage = "图片还没上传完，等一下再发"
            return
        }
        composerBusy = true
        composerMessage = null

        val payload = JSONObject().apply {
            put("title", draftTitle.trim())
            put("content", toHtml(draftBody) + imageFigures())
            put("status", status)
            selectedCategoryId?.let { put("categories", org.json.JSONArray().put(it)) }
        }

        WebViewApi(webView).call("POST", "/wp-json/wp/v2/posts", payload) { code, body ->
            composerBusy = false
            when {
                code == 200 || code == 201 -> {
                    val json = runCatching { JSONObject(body) }.getOrNull()
                    val link = json?.optString("link").orEmpty()
                    getSharedPreferences("composer", MODE_PRIVATE).edit().clear().apply()
                    draftTitle = ""
                    draftBody = ""
                    composerImages = emptyList()
                    showComposer = false
                    if (status == "publish" && link.isNotEmpty()) {
                        Toast.makeText(this, "已发布", Toast.LENGTH_SHORT).show()
                        webView.loadUrl(link)
                    } else {
                        Toast.makeText(this, "已存草稿，可在后台继续编辑", Toast.LENGTH_SHORT).show()
                    }
                }
                code == 401 || code == 403 ->
                    composerMessage = "登录已过期，请回站点重新登录"
                else ->
                    composerMessage = "保存失败（$code）${body.take(120)}"
            }
        }
    }

    /**
     * 编辑已有文章：只提交改动过的字段。
     * 如果用户只改了分类，正文一个字节都不动，原有排版和图片完全保留。
     */
    private fun submitEdit() {
        val id = editingPostId ?: return
        if (composerBusy) return
        if (draftTitle.isBlank()) {
            composerMessage = "标题不能为空"
            return
        }
        if (composerImages.any { it.status != "done" }) {
            composerMessage = "图片还没上传完，等一下再保存"
            return
        }
        composerBusy = true
        composerMessage = null

        val payload = JSONObject()
        selectedCategoryId?.let { payload.put("categories", org.json.JSONArray().put(it)) }
        if (draftTitle.trim() != originalTitle.trim()) {
            payload.put("title", draftTitle.trim())
        }
        val currentUrls = composerImages.mapNotNull { it.remoteUrl }
        val imagesChanged = currentUrls.toSet() != keptImages.toSet()
        val textChanged = draftBody.trim() != originalBody.trim()
        if (textChanged || imagesChanged) {
            val extra = currentUrls.joinToString("\n") { u ->
                "<figure class=\"wp-block-image\"><img src=\"$u\" alt=\"\" /></figure>"
            }
            payload.put("content", toHtml(draftBody) + if (extra.isEmpty()) "" else "\n" + extra)
        }
        if (payload.length() == 0) {
            composerBusy = false
            composerMessage = "没有改动"
            return
        }

        WebViewApi(webView).call("POST", "/wp-json/wp/v2/posts/$id", payload) { code, body ->
            composerBusy = false
            if (code == 200 || code == 201) {
                val link = runCatching { JSONObject(body).optString("link") }.getOrDefault("")
                closeComposer()
                Toast.makeText(this, "已更新", Toast.LENGTH_SHORT).show()
                if (link.isNotEmpty()) webView.loadUrl(link)
            } else if (code == 401 || code == 403) {
                composerMessage = "登录已过期，请回站点重新登录"
            } else {
                composerMessage = "更新失败（$code）${body.take(120)}"
            }
        }
    }

    /** 已上传的图片，按顺序接在正文后面。 */
    private fun imageFigures(): String {
        val urls = composerImages.mapNotNull { it.remoteUrl }
        if (urls.isEmpty()) return ""
        return urls.joinToString("\n") { url ->
            "<figure class=\"wp-block-image\"><img src=\"$url\" alt=\"\" /></figure>"
        }
    }

    /** 纯文本 → Gutenberg 段落：空行分段，段内换行用 <br>。 */
    private fun toHtml(text: String): String {
        return text.replace("\r\n", "\n")
            .split(Regex("\n\\s*\n"))
            .filter { it.isNotBlank() }
            .joinToString("\n") { para ->
                "<p>" + escapeHtml(para.trim()).replace("\n", "<br>") + "</p>"
            }
    }

    private fun escapeHtml(s: String): String = s
        .replace("&", "&amp;")
        .replace("<", "&lt;")
        .replace(">", "&gt;")
        .replace("\"", "&quot;")

    // ---------- 其它 ----------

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

    /** 网页里的 window.prompt() → 原生输入框 */
    private fun showPromptDialog(
        message: String,
        defaultValue: String,
        result: android.webkit.JsPromptResult
    ) {
        val input = android.widget.EditText(this).apply {
            setText(defaultValue)
            setSingleLine()
            setSelection(text.length)
        }
        android.app.AlertDialog.Builder(this)
            .setTitle(message.ifBlank { "输入" })
            .setView(input)
            .setPositiveButton("确定") { _, _ -> result.confirm(input.text.toString()) }
            .setNegativeButton("取消") { _, _ -> result.cancel() }
            .setOnCancelListener { result.cancel() }
            .show()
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
        flushDraft()
        super.onStop()
    }

    override fun onDestroy() {
        webView.destroy()
        super.onDestroy()
    }
}
