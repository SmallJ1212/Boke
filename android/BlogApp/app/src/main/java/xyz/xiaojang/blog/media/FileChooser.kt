package xyz.xiaojang.blog.media

import android.content.Intent
import android.webkit.WebChromeClient

/**
 * 把 WebView 的文件选择请求翻译成一个系统选择器 Intent。
 * 站点用的是标准 <input type="file">，这里不需要任何后端配合。
 */
object FileChooser {

    fun buildIntent(params: WebChromeClient.FileChooserParams?): Intent {
        val mimeTypes = params?.acceptTypes?.filter { it.isNotBlank() }.orEmpty()
        val type = when {
            mimeTypes.isEmpty() -> "*/*"
            mimeTypes.any { it.startsWith("image/") } && mimeTypes.size == 1 -> mimeTypes.first()
            else -> "*/*"
        }

        return Intent(Intent.ACTION_GET_CONTENT).apply {
            addCategory(Intent.CATEGORY_OPENABLE)
            this.type = type
            putExtra(
                Intent.EXTRA_ALLOW_MULTIPLE,
                params?.mode == WebChromeClient.FileChooserParams.MODE_OPEN_MULTIPLE
            )
        }
    }
}
