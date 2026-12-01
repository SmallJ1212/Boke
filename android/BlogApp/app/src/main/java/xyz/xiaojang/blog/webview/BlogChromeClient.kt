package xyz.xiaojang.blog.webview

import android.net.Uri
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebView

/**
 * 只做三件事：进度、文件选择（相册/文件）、控制台日志。
 * 文件选择的 ActivityResult 逻辑放在 MainActivity，这里只把回调转出去。
 */
class BlogChromeClient(
    private val onProgress: (Int) -> Unit,
    private val onFileChooser: (ValueCallback<Array<Uri>>, WebChromeClient.FileChooserParams?) -> Unit
) : WebChromeClient() {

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
