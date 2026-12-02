package xyz.xiaojang.blog.media

import android.content.Context
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.net.Uri
import android.os.Handler
import android.os.Looper
import android.webkit.CookieManager
import org.json.JSONObject
import xyz.xiaojang.blog.config.AppConfig
import java.io.ByteArrayOutputStream
import java.net.HttpURLConnection
import java.net.URL
import java.util.UUID

/**
 * 把相册里的图上传到 WordPress 媒体库。
 *
 * 走原生 HTTP，是因为 JS 拿不到相册文件的字节；
 * Cookie 直接从 WebView 的 CookieManager 读，nonce 由 [xyz.xiaojang.blog.webview.WebViewApi] 取。
 */
object PhotoUploader {

    private val main = Handler(Looper.getMainLooper())

    data class Uploaded(val id: Int, val url: String)

    /** 压缩到长边 2000px、JPEG 85，手机原图动辄 5MB，直接传太费流量。 */
    private fun compress(context: Context, uri: Uri): ByteArray? {
        return try {
            val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
            context.contentResolver.openInputStream(uri)?.use {
                BitmapFactory.decodeStream(it, null, bounds)
            }
            var sample = 1
            val maxEdge = maxOf(bounds.outWidth, bounds.outHeight)
            while (maxEdge / sample > 2400) sample *= 2

            val opts = BitmapFactory.Options().apply { inSampleSize = sample }
            val bitmap = context.contentResolver.openInputStream(uri)?.use {
                BitmapFactory.decodeStream(it, null, opts)
            } ?: return null

            val scaled = if (maxOf(bitmap.width, bitmap.height) > 2000) {
                val ratio = 2000f / maxOf(bitmap.width, bitmap.height)
                Bitmap.createScaledBitmap(
                    bitmap,
                    (bitmap.width * ratio).toInt(),
                    (bitmap.height * ratio).toInt(),
                    true
                )
            } else {
                bitmap
            }
            ByteArrayOutputStream().use { out ->
                scaled.compress(Bitmap.CompressFormat.JPEG, 85, out)
                out.toByteArray()
            }
        } catch (e: Exception) {
            null
        }
    }

    fun upload(
        context: Context,
        uri: Uri,
        nonce: String,
        onResult: (Uploaded?, String?) -> Unit
    ) {
        Thread {
            var error: String? = null
            var uploaded: Uploaded? = null
            try {
                val bytes = compress(context, uri) ?: throw IllegalStateException("读不出图片")
                val cookie = CookieManager.getInstance().getCookie(AppConfig.baseUrl).orEmpty()
                val boundary = "----xj" + UUID.randomUUID().toString().replace("-", "")
                val fileName = "phone-" + System.currentTimeMillis() + ".jpg"

                val conn = URL(AppConfig.baseUrl + "/wp-json/wp/v2/media").openConnection() as HttpURLConnection
                conn.requestMethod = "POST"
                conn.doOutput = true
                conn.connectTimeout = 20000
                conn.readTimeout = 60000
                conn.setRequestProperty("Content-Type", "multipart/form-data; boundary=$boundary")
                conn.setRequestProperty("X-WP-Nonce", nonce)
                conn.setRequestProperty("User-Agent", "XiaoJiangApp/upload")
                if (cookie.isNotEmpty()) conn.setRequestProperty("Cookie", cookie)

                conn.outputStream.use { out ->
                    fun write(s: String) = out.write(s.toByteArray())
                    write("--$boundary\r\n")
                    write("Content-Disposition: form-data; name=\"file\"; filename=\"$fileName\"\r\n")
                    write("Content-Type: image/jpeg\r\n\r\n")
                    out.write(bytes)
                    write("\r\n--$boundary--\r\n")
                }

                val code = conn.responseCode
                val text = (if (code in 200..299) conn.inputStream else conn.errorStream)
                    ?.bufferedReader()?.use { it.readText() }.orEmpty()
                conn.disconnect()

                if (code in 200..299) {
                    val json = JSONObject(text)
                    uploaded = Uploaded(json.optInt("id"), json.optString("source_url"))
                } else {
                    error = "上传失败（$code）"
                }
            } catch (e: Exception) {
                error = "上传异常：${e.message}"
            }
            main.post { onResult(uploaded, error) }
        }.start()
    }
}
