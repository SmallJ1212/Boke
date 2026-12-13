# 博客（站点 + Android 客户端）

个人博客的一体化仓库：WordPress 站点的自定义逻辑、Android 原生壳客户端、部署与运维脚本。

- **站点**：WordPress + Sakurairo 主题，阿里云轻量 2C2G，`http://106.14.84.210`（未备案，暂用裸 IP）
- **客户端**：Kotlin + WebView 壳，当前 1.7.0
- **当前状态与运维细节**：见 **[项目现状.md](项目现状.md)** ← 接手先读这个

---

## 项目原则

> **能在站点层（mu-plugin）解决的，一律不动手机 App。**

| 层 | 手段 | 成本 |
|---|---|---|
| 首选 | `site/*.php`（mu-plugin） | 改完部署，10 秒生效 |
| 次选 | 主题设置 / WP 后台 | 点几下 |
| 最后 | 改 `android/BlogApp` | 重签名 + 重打包 + 覆盖安装 |

只有 **WebView 引擎本身的能力缺口** 才必须动客户端，历史上仅一处（`window.prompt` → `onJsPrompt`）。

---

## 目录结构

```
项目现状.md              现状、部署、备份恢复、技术债 —— 权威文档
README.md                本文件

site/                    ★ 站点自定义逻辑（mu-plugin 源码，改这里再部署）
  mobile-shell.php         字体自托管、封面回退、预取/过渡/灯箱、目录、归档修复…
  xj-album.php             相册（分类法 + 上传 + 封面）、评论删除、登录免缓存
  icons/                   App 图标与 favicon 最终产物
  make_icons.py            图标生成脚本

android/BlogApp/         ★ Android 客户端源码
  app/src/main/java/xyz/xiaojang/blog/
    MainActivity.kt          主体
    webview/                 WebView 配置、JS 桥、注入 CSS、vh 单位修复
    ui/                      首屏 / 编辑器 Compose 界面
    media/ storage/          选图上传、下载

tools/                   部署与运维脚本
  deploy-site.ps1          ★ 部署 mu-plugin（scp → php -l 门禁 → 覆盖 → 清缓存）
  blog-backup.sh           服务器每日备份脚本源码（线上在 /root/blog-backup.sh）
  remote.ps1               SSH 远程执行辅助
  console-deploy.ps1       阿里云控制台应急部署（SSH 挂了才用）
  audit-*.ps1              页面审计（CDP 驱动）
  server-probes/           一次性服务器探针（require wp-load.php，需服务器写权限）
  history/                 历史一次性补丁脚本，仅存档

docs/
  reports/               分析报告-阶段一、设计文档-阶段二（Markdown 源）
  history/               方案、清单、进度、服务器配置等历史文档

analysis/                阶段一的实测证据：抓取的 HTML/JS/CSS、审计 JSON、引用到的截图
```

---

## 快速上手

### 改站点

```powershell
# 1. 编辑 site/mobile-shell.php 或 site/xj-album.php
# 2. 部署（含 php -l 语法门禁，语法错不会白屏）
.\tools\deploy-site.ps1

# 只部署一个文件
.\tools\deploy-site.ps1 -Files xj-album.php
```

### 改客户端

```powershell
cd android/BlogApp
gradle assembleRelease
adb install -r app\build\outputs\apk\release\app-release.apk
```

签名不变可直接覆盖安装。**签名密钥 `secrets/blog-release.jks` 不进仓库**，丢了就再也覆盖升级不了（详见 [项目现状.md](项目现状.md) 第五节）。

### 上服务器

```powershell
ssh -i "$env:USERPROFILE\.ssh\id_ed25519" root@106.14.84.210
```

### 备份

服务器每日 03:30 自动备份到 `/www/backup/YYYY-MM-DD/`，保留 7 天，日志 `/root/backup.log`。
备份脚本会自校验（gzip 完整性、大小下限、`wp_posts` 存在、dump 完成标记），不过关不会落地。
恢复步骤见 [项目现状.md](项目现状.md) 第四节。

---

## 不进仓库的东西

| 路径 | 原因 |
|---|---|
| `secrets/` | 签名密钥与口令，泄露即可伪造你的 App 更新 |
| `dist/` | APK、docx、pdf 等二进制。APK 走 GitHub Releases；docx/pdf 的源是 `docs/reports/*.md`（阶段一可用 `tools/build_report_docx.py` 再生，阶段二暂无生成脚本） |
| `analysis/render/*.png` | 迭代过程中的截图，只保留被文档引用的那些 |
| `shots/`、`*.log` | 本地临时文件 |

---

## 已知限制

- **站点是 HTTP 明文**：登录与发文可被同网段截获。域名 `wz-gzh.xyz` 已解析到服务器但**未备案，被阿里云拦截返回 403**（实测 `Server: Beaver`），所以 HTTPS 暂时上不了。
- 页面缓存（Cache Enabler）会缓存匿名版页面，登录用户可能看到缺按钮的旧页面 —— 已加登录用户免缓存兜底。
