package xyz.xiaojang.blog.webview

import android.net.Uri
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.JsPromptResult
import android.webkit.WebView

/**
 * 只做三件事：进度、文件选择（相册/文件）、控制台日志。
 * 文件选择的 ActivityResult 逻辑放在 MainActivity，这里只把回调转出去。
 */
class BlogChromeClient(
    private val onProgress: (Int) -> Unit,
    private val onFileChooser: (ValueCallback<Array<Uri>>, WebChromeClient.FileChooserParams?) -> Unit,
    private val onJsPrompt: (String, String, JsPromptResult) -> Unit = { _, _, r -> r.cancel() }
) : WebChromeClient() {

    /**
     * WebView 默认不实现 prompt：不接管的话 `window.prompt()` 直接返回 null，
     * 页面上「新建××」之类靠 prompt 拿输入的按钮会表现为点了没反应。
     */
    override fun onJsPrompt(
        view: WebView?,
        url: String?,
        message: String?,
        defaultValue: String?,
        result: JsPromptResult?
    ): Boolean {
        if (result == null) return false
        onJsPrompt(message.orEmpty(), defaultValue.orEmpty(), result)
        return true
    }

    override fun onProgressChanged(view: WebView, newProgress: Int) {
        onProgress(newProgress)
    }

    override fun onShowFileChooser(
        webView: WebView,
        filePathCallback: ValueCallback<Array<Uri>>,
        fileChooserParams: FileChooserParams
    ): Boolean {
        onFileChooser(filePathCallback, fileChooserParams)
        return true
    }
}
