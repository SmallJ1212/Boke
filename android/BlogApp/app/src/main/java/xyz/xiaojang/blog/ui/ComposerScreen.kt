package xyz.xiaojang.blog.ui

import android.graphics.BitmapFactory
import android.net.Uri
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext

private val SurfaceBg = Color(0xFF0E1013)
private val FieldBg = Color(0xFF16191E)
private val Accent = Color(0xFF3B82F6)
private val Muted = Color(0xFF9AA0A6)

/** 编辑页里的一张待发图片。 */
data class ComposerImage(
    val id: String,
    val uri: Uri,
    val status: String = "pending", // pending / uploading / done / failed
    val remoteUrl: String? = null,
    val note: String = ""
)

/**
 * 记事本式写文章页：标题一行 + 正文一大块 + 底部图片条，没有区块、没有工具栏。
 * 内容按空行自动分段，提交时再转成 HTML 段落，图片接在正文后面。
 */
@Composable
fun ComposerScreen(
    title: String,
    body: String,
    busy: Boolean,
    message: String?,
    images: List<ComposerImage>,
    editing: Boolean = false,
    categories: List<Pair<Int, String>>,
    selectedCategoryId: Int?,
    creatingCategory: Boolean,
    onSelectCategory: (Int) -> Unit,
    onCreateCategory: (String) -> Unit,
    onTitleChange: (String) -> Unit,
    onBodyChange: (String) -> Unit,
    onAddImages: () -> Unit,
    onRemoveImage: (String) -> Unit,
    onClose: () -> Unit,
    onSaveDraft: () -> Unit,
    onPublish: () -> Unit
) {
    val uploading = images.any { it.status == "pending" || it.status == "uploading" }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(SurfaceBg)
            .imePadding()
    ) {
        // 顶栏
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(start = 4.dp, end = 12.dp, top = 6.dp, bottom = 2.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            TextButton(onClick = onClose) {
                Text("关闭", color = Muted, fontSize = 15.sp)
            }
            Spacer(modifier = Modifier.weight(1f))
            Text(if (editing) "编辑文章" else "新文章", color = Color(0xFFE8EAED), fontSize = 16.sp, fontWeight = FontWeight.Medium)
            Spacer(modifier = Modifier.weight(1f))
            TextButton(onClick = onAddImages) {
                Text("+ 图片", color = Accent, fontSize = 15.sp)
            }
            Text("${body.length} 字", color = Muted, fontSize = 13.sp)
        }

        if (busy) {
            LinearProgressIndicator(
                modifier = Modifier
                    .fillMaxWidth()
                    .height(2.dp),
                color = Accent,
                trackColor = Color.Transparent
            )
        } else {
            Spacer(modifier = Modifier.height(2.dp))
        }

        // 标题
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 20.dp, vertical = 14.dp)
        ) {
            if (title.isEmpty()) {
                Text("标题", color = Color(0xFF5A6068), fontSize = 22.sp, fontWeight = FontWeight.Medium)
            }
            BasicTextField(
                value = title,
                onValueChange = onTitleChange,
                modifier = Modifier.fillMaxWidth(),
                textStyle = TextStyle(
                    color = Color(0xFFF2F4F7),
                    fontSize = 22.sp,
                    fontWeight = FontWeight.Medium
                ),
                cursorBrush = SolidColor(Accent),
                singleLine = true,
                keyboardOptions = KeyboardOptions(imeAction = ImeAction.Next)
            )
        }

        // 正文
        Box(
            modifier = Modifier
                .weight(1f)
                .fillMaxWidth()
                .padding(horizontal = 20.dp)
                .background(FieldBg, shape = MaterialTheme.shapes.medium)
                .padding(14.dp)
        ) {
            if (body.isEmpty()) {
                Text("开始写…", color = Color(0xFF5A6068), fontSize = 17.sp, lineHeight = 26.sp)
            }
            BasicTextField(
                value = body,
                onValueChange = onBodyChange,
                modifier = Modifier
                    .fillMaxSize()
                    .verticalScroll(rememberScrollState()),
                textStyle = TextStyle(
                    color = Color(0xFFE3E6EA),
                    fontSize = 17.sp,
                    lineHeight = 26.sp
                ),
                cursorBrush = SolidColor(Accent),
                keyboardOptions = KeyboardOptions(imeAction = ImeAction.Default)
            )
        }

        // 分类
        CategoryRow(
            categories = categories,
            selectedId = selectedCategoryId,
            creating = creatingCategory,
            onSelect = onSelectCategory,
            onCreate = onCreateCategory
        )

        // 图片条
        if (images.isNotEmpty()) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 16.dp, vertical = 10.dp)
                    .horizontalScroll(rememberScrollState()),
                horizontalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                images.forEach { item ->
                    ImageThumb(item = item, onRemove = { onRemoveImage(item.id) })
                }
            }
        }

        if (!message.isNullOrBlank()) {
            Text(
                text = message,
                color = if (message.contains("失败") || message.contains("登录") || message.contains("图片"))
                    Color(0xFFEF9A9A) else Muted,
                fontSize = 13.sp,
                modifier = Modifier.padding(horizontal = 20.dp, vertical = 6.dp)
            )
        } else {
            Spacer(modifier = Modifier.height(8.dp))
        }

        // 底栏
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 16.dp, vertical = 10.dp),
            horizontalArrangement = Arrangement.spacedBy(10.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            OutlinedButton(
                onClick = onSaveDraft,
                enabled = !busy && !uploading && (title.isNotBlank() || body.isNotBlank()),
                modifier = Modifier.weight(1f)
            ) {
                Text(if (uploading) "图片上传中" else if (editing) "取消" else "存草稿", fontSize = 15.sp)
            }
            Button(
                onClick = onPublish,
                enabled = !busy && !uploading && title.isNotBlank(),
                modifier = Modifier.weight(1f),
                colors = ButtonDefaults.buttonColors(containerColor = Accent)
            ) {
                Text(if (editing) "保存" else "发布", fontSize = 15.sp)
            }
        }
    }
}

@Composable
private fun CategoryRow(
    categories: List<Pair<Int, String>>,
    selectedId: Int?,
    creating: Boolean,
    onSelect: (Int) -> Unit,
    onCreate: (String) -> Unit
) {
    var showDialog by remember { mutableStateOf(false) }
    var name by remember { mutableStateOf("") }

    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 16.dp, vertical = 2.dp)
            .horizontalScroll(rememberScrollState()),
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Text("分类", color = Muted, fontSize = 12.sp)

        categories.forEach { (id, label) ->
            val selected = id == selectedId
            Box(
                modifier = Modifier
                    .clip(RoundedCornerShape(14.dp))
                    .background(if (selected) Accent else FieldBg)
                    .padding(horizontal = 12.dp, vertical = 6.dp)
            ) {
                Text(
                    text = label,
                    color = if (selected) Color.White else Color(0xFFC7CCD3),
                    fontSize = 13.sp,
                    modifier = Modifier
                        .clip(RoundedCornerShape(14.dp))
                        .clickable { onSelect(id) }
                )
            }
        }

        Box(
            modifier = Modifier
                .clip(RoundedCornerShape(14.dp))
                .background(Color(0xFF1E242C))
                .padding(horizontal = 12.dp, vertical = 6.dp)
        ) {
            Text(
                text = if (creating) "新建中…" else "＋ 新建分类",
                color = Accent,
                fontSize = 13.sp,
                modifier = Modifier.clickable(enabled = !creating) { showDialog = true }
            )
        }
    }

    if (showDialog) {
        androidx.compose.material3.AlertDialog(
            onDismissRequest = { showDialog = false },
            title = { Text("新建分类") },
            text = {
                BasicTextField(
                    value = name,
                    onValueChange = { name = it },
                    textStyle = TextStyle(color = Color(0xFFF2F4F7), fontSize = 16.sp),
                    cursorBrush = SolidColor(Accent),
                    singleLine = true,
                    modifier = Modifier
                        .fillMaxWidth()
                        .background(FieldBg, shape = RoundedCornerShape(8.dp))
                        .padding(12.dp)
                )
            },
            confirmButton = {
                TextButton(
                    onClick = {
                        if (name.isBlank()) return@TextButton
                        onCreate(name.trim())
                        showDialog = false
                        name = ""
                    }
                ) { Text("创建") }
            },
            dismissButton = {
                TextButton(onClick = { showDialog = false }) { Text("取消", color = Muted) }
            }
        )
    }
}

private val thumbCache = android.util.LruCache<String, androidx.compose.ui.graphics.ImageBitmap>(24)

@Composable
private fun ImageThumb(item: ComposerImage, onRemove: () -> Unit) {
    val context = LocalContext.current
    val remote = item.uri.scheme?.startsWith("http") == true
    var bitmap by remember(item.uri) {
        mutableStateOf(if (remote) thumbCache.get(item.uri.toString()) else null)
    }

    LaunchedEffect(item.uri) {
        if (bitmap != null) return@LaunchedEffect
        bitmap = withContext(Dispatchers.IO) {
            runCatching {
                if (remote) {
                    // 已有文章的图片：从服务器拉一次，压到小尺寸
                    val bytes = java.net.URL(item.uri.toString()).openStream().use { it.readBytes() }
                    val opts = BitmapFactory.Options().apply { inSampleSize = 4 }
                    BitmapFactory.decodeByteArray(bytes, 0, bytes.size, opts)
                        ?.asImageBitmap()
                        ?.also { thumbCache.put(item.uri.toString(), it) }
                } else {
                    context.contentResolver.openInputStream(item.uri)?.use { stream ->
                        BitmapFactory.decodeStream(stream)?.asImageBitmap()
                    }
                }
            }.getOrNull()
        }
    }

    Box(modifier = Modifier.size(64.dp)) {
        Box(
            modifier = Modifier
                .fillMaxSize()
                .clip(RoundedCornerShape(10.dp))
                .background(FieldBg),
            contentAlignment = Alignment.Center
        ) {
            val bmp = bitmap
            if (bmp != null) {
                Image(
                    bitmap = bmp,
                    contentDescription = null,
                    modifier = Modifier.fillMaxSize(),
                    contentScale = ContentScale.Crop
                )
            } else {
                Text("…", color = Muted, fontSize = 14.sp)
            }
        }

        // 状态角标 + 删除
        val badge = when (item.status) {
            "done" -> "✓"
            "failed" -> "!"
            "uploading" -> "…"
            else -> "…"
        }
        Box(
            modifier = Modifier
                .align(Alignment.BottomStart)
                .padding(4.dp)
                .clip(RoundedCornerShape(6.dp))
                .background(
                    when (item.status) {
                        "done" -> Color(0xFF2E7D32)
                        "failed" -> Color(0xFFB71C1C)
                        else -> Color(0xFF37474F)
                    }
                )
                .padding(horizontal = 5.dp, vertical = 1.dp)
        ) {
            Text(badge, color = Color.White, fontSize = 10.sp)
        }
        Box(
            modifier = Modifier
                .align(Alignment.TopEnd)
                .padding(2.dp)
                .size(20.dp)
                .clip(RoundedCornerShape(10.dp))
                .background(Color(0xCC000000)),
            contentAlignment = Alignment.Center
        ) {
            TextButton(
                onClick = onRemove,
                modifier = Modifier.size(20.dp),
                contentPadding = androidx.compose.foundation.layout.PaddingValues(0.dp)
            ) {
                Text("×", color = Color.White, fontSize = 13.sp)
            }
        }
    }
}
