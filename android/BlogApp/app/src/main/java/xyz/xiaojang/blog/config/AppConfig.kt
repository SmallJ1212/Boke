package xyz.xiaojang.blog.config

import android.net.Uri
import xyz.xiaojang.blog.BuildConfig

/**
 * 站点地址与桥接版本集中在这里。
 *
 * D1 决策：备案完成前先走 IP + HTTP，因此 baseUrl 是构建期可覆盖的字段：
 *   ./gradlew assembleDebug -PblogBaseUrl=https://wz-gzh.xyz
 * 域名上线后只改这一处，业务代码不用动。
 */
object AppConfig {

    /** 站点根地址，去掉结尾斜杠。 */
    val baseUrl: String = BuildConfig.BASE_URL.trimEnd('/')

    /** 启动页。 */
    val startUrl: String = "$baseUrl/"

    /** 允许在 WebView 内直接加载的 host（站内链接）。 */
    val host: String = Uri.parse(baseUrl).host.orEmpty()

    /** 桥接注入与页面来源校验用的 origin，例如 http://106.14.84.210。 */
    val origin: String = run {
        val uri = Uri.parse(baseUrl)
        val port = if (uri.port > 0) ":${uri.port}" else ""
        "${uri.scheme}://${uri.host}$port"
    }

    const val BRIDGE_NAME = "NativeBridge"

    /** 桥接协议版本：页面侧按这个数字判断能力，不匹配就降级成纯网页。 */
    const val BRIDGE_VERSION = 1

    val appVersion: String = BuildConfig.VERSION_NAME

    /** App 自己的 UA 标记，便于服务端或排查时区分「这是客户端」。 */
    val userAgentSuffix: String = " XiaoJiangApp/${BuildConfig.VERSION_NAME}"
}
