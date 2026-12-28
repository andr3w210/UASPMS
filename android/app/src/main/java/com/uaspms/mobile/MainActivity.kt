package com.uaspms.mobile

import android.annotation.SuppressLint
import android.Manifest
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.provider.MediaStore
import android.view.Menu
import android.view.MenuItem
import android.view.MotionEvent
import android.view.View
import android.view.ViewConfiguration
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebResourceResponse
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.Toast
import androidx.activity.result.ActivityResultLauncher
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.FileProvider
import androidx.core.content.ContextCompat
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
import com.google.android.material.floatingactionbutton.FloatingActionButton
import java.io.File
import java.io.IOException
import java.net.HttpURLConnection
import java.net.URL
import org.json.JSONObject
import kotlin.math.abs
import kotlin.math.max
import kotlin.math.min

class MainActivity : AppCompatActivity() {

    private lateinit var webView: WebView
    private lateinit var swipeRefreshLayout: SwipeRefreshLayout
    private lateinit var scanFab: FloatingActionButton
    private var filePathCallback: ValueCallback<Array<Uri>>? = null
    private var cameraImageUri: Uri? = null
    private var currentBaseUrlIndex = 0
    private var resolvedBaseUrls: List<String> = emptyList()

    private lateinit var fileChooserLauncher: ActivityResultLauncher<Intent>
    private val smsGatewayPermissionLauncher = registerForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { grants ->
        if (grants[Manifest.permission.SEND_SMS] == true || hasSmsPermission()) {
            startSmsGateway()
        } else {
            Toast.makeText(this, "SMS permission is required for the phone gateway.", Toast.LENGTH_LONG).show()
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_main)

        webView = findViewById(R.id.webView)
        swipeRefreshLayout = findViewById(R.id.swipeRefreshLayout)
        scanFab = findViewById(R.id.scanFab)
        clearLegacyServerSettings()
        scanFab.setOnClickListener {
            launchQrScanner()
        }
        configureMovableScanFab()

        fileChooserLauncher = registerForActivityResult(ActivityResultContracts.StartActivityForResult()) { result ->
            val callback = filePathCallback
            if (callback == null) {
                return@registerForActivityResult
            }

            val results = mutableListOf<Uri>()

            if (result.resultCode == RESULT_OK) {
                val dataUri = result.data?.data
                if (dataUri != null) {
                    results.add(dataUri)
                } else if (cameraImageUri != null) {
                    results.add(cameraImageUri!!)
                }
            }

            callback.onReceiveValue(if (results.isEmpty()) null else results.toTypedArray())
            filePathCallback = null
            cameraImageUri = null
        }

        configureWebView()
        configurePullToRefresh()

        if (savedInstanceState == null) {
            val scanUrl = intent.getStringExtra("SCAN_URL")
            if (scanUrl != null) {
                webView.loadUrl(scanUrl)
            } else {
                loadHome()
            }
        }
    }

    @SuppressLint("SetJavaScriptEnabled")
    private fun configureWebView() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            webView.importantForAutofill = View.IMPORTANT_FOR_AUTOFILL_YES
        }

        val settings = webView.settings
        settings.javaScriptEnabled = true
        settings.domStorageEnabled = true
        settings.allowFileAccess = true
        settings.loadsImagesAutomatically = true
        settings.mixedContentMode = WebSettings.MIXED_CONTENT_COMPATIBILITY_MODE
        settings.cacheMode = WebSettings.LOAD_NO_CACHE

        webView.webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(view: WebView?, request: WebResourceRequest?): Boolean {
                return false
            }

            override fun onPageFinished(view: WebView?, url: String?) {
                super.onPageFinished(view, url)
                swipeRefreshLayout.isRefreshing = false
            }

            override fun onReceivedError(
                view: WebView?,
                request: WebResourceRequest?,
                error: WebResourceError?
            ) {
                super.onReceivedError(view, request, error)
                val failingUrl = request?.url?.toString() ?: return
                if (request.isForMainFrame && tryFallbackUrl(failingUrl)) {
                    return
                }
                if (request.isForMainFrame) {
                    swipeRefreshLayout.isRefreshing = false
                }
            }

            override fun onReceivedHttpError(
                view: WebView?,
                request: WebResourceRequest?,
                errorResponse: WebResourceResponse?
            ) {
                super.onReceivedHttpError(view, request, errorResponse)
                val failingUrl = request?.url?.toString() ?: return
                if (request.isForMainFrame && tryFallbackUrl(failingUrl)) {
                    return
                }
                if (request.isForMainFrame) {
                    swipeRefreshLayout.isRefreshing = false
                }
            }
        }

        webView.webChromeClient = object : WebChromeClient() {
            override fun onShowFileChooser(
                webView: WebView?,
                filePathCallback: ValueCallback<Array<Uri>>?,
                fileChooserParams: FileChooserParams?
            ): Boolean {
                this@MainActivity.filePathCallback?.onReceiveValue(null)
                this@MainActivity.filePathCallback = filePathCallback

                val contentSelectionIntent = Intent(Intent.ACTION_GET_CONTENT).apply {
                    addCategory(Intent.CATEGORY_OPENABLE)
                    type = "*/*"
                    putExtra(Intent.EXTRA_MIME_TYPES, arrayOf("image/*", "application/pdf"))
                }

                val captureIntent = Intent(MediaStore.ACTION_IMAGE_CAPTURE)
                if (captureIntent.resolveActivity(packageManager) != null) {
                    val imageUri = createImageUri()
                    if (imageUri != null) {
                        cameraImageUri = imageUri
                        captureIntent.putExtra(MediaStore.EXTRA_OUTPUT, imageUri)
                        captureIntent.addFlags(Intent.FLAG_GRANT_WRITE_URI_PERMISSION)
                        captureIntent.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
                    }
                }

                val chooserIntents = mutableListOf<Intent>()
                if (cameraImageUri != null) {
                    chooserIntents.add(captureIntent)
                }

                val chooser = Intent(Intent.ACTION_CHOOSER).apply {
                    putExtra(Intent.EXTRA_INTENT, contentSelectionIntent)
                    putExtra(Intent.EXTRA_TITLE, getString(R.string.file_chooser_title))
                    putExtra(Intent.EXTRA_INITIAL_INTENTS, chooserIntents.toTypedArray())
                }

                fileChooserLauncher.launch(chooser)
                return true
            }
        }
    }

    @SuppressLint("ClickableViewAccessibility")
    private fun configureMovableScanFab() {
        val touchSlop = ViewConfiguration.get(this).scaledTouchSlop
        var downRawX = 0f
        var downRawY = 0f
        var startX = 0f
        var startY = 0f
        var dragged = false

        scanFab.setOnTouchListener { view, event ->
            when (event.actionMasked) {
                MotionEvent.ACTION_DOWN -> {
                    view.animate().cancel()
                    downRawX = event.rawX
                    downRawY = event.rawY
                    startX = view.x
                    startY = view.y
                    dragged = false
                    true
                }
                MotionEvent.ACTION_MOVE -> {
                    val deltaX = event.rawX - downRawX
                    val deltaY = event.rawY - downRawY
                    if (!dragged && (abs(deltaX) > touchSlop || abs(deltaY) > touchSlop)) {
                        dragged = true
                    }

                    val parentView = view.parent as? android.view.View ?: return@setOnTouchListener true
                    val maxX = max(0f, (parentView.width - view.width).toFloat())
                    val maxY = max(0f, (parentView.height - view.height).toFloat())
                    view.x = min(max(0f, startX + deltaX), maxX)
                    view.y = min(max(0f, startY + deltaY), maxY)
                    true
                }
                MotionEvent.ACTION_UP -> {
                    if (!dragged) {
                        view.performClick()
                    } else {
                        val parentView = view.parent as? android.view.View ?: return@setOnTouchListener true
                        val maxX = max(0f, (parentView.width - view.width).toFloat())
                        val maxY = max(0f, (parentView.height - view.height).toFloat())
                        val snapToHorizontalEdge = minOf(view.x, maxX - view.x) <= minOf(view.y, maxY - view.y)
                        val animation = view.animate()
                            .setDuration(180L)
                            .setInterpolator(android.view.animation.DecelerateInterpolator())
                        if (snapToHorizontalEdge) {
                            animation.x(if (view.x <= maxX / 2f) 0f else maxX)
                        } else {
                            animation.y(if (view.y <= maxY / 2f) 0f else maxY)
                        }
                        animation.start()
                    }
                    true
                }
                MotionEvent.ACTION_CANCEL -> true
                else -> false
            }
        }
    }

    private fun configurePullToRefresh() {
        swipeRefreshLayout.setOnRefreshListener {
            webView.reload()
        }
        swipeRefreshLayout.setOnChildScrollUpCallback { _, _ ->
            webView.scrollY > 0
        }
    }

    private fun loadHome() {
        val fallbackUrls = orderedBaseUrls(listOf(BuildConfig.LOCAL_BASE_URL, BuildConfig.BASE_URL))

        Thread {
            val syncedUrls = fetchServerConfiguredUrls(fallbackUrls)
            val urlsToUse = syncedUrls ?: fallbackUrls
            runOnUiThread {
                resolvedBaseUrls = urlsToUse
                currentBaseUrlIndex = 0
                val homeUrl = resolvedBaseUrls.getOrElse(0) { BuildConfig.BASE_URL }
                webView.loadUrl(homeUrl)
            }
        }.start()
    }

    private fun tryFallbackUrl(failingUrl: String): Boolean {
        val urls = availableBaseUrls()
        val failingBaseUrl = urls.getOrNull(currentBaseUrlIndex)
        if (failingBaseUrl == null || !failingUrl.startsWith(failingBaseUrl)) {
            return false
        }

        val nextBaseUrl = urls.getOrNull(currentBaseUrlIndex + 1) ?: return false
        currentBaseUrlIndex += 1
        webView.loadUrl(failingUrl.replaceFirst(failingBaseUrl, nextBaseUrl))
        return true
    }

    private fun currentBaseUrl(): String {
        val urls = availableBaseUrls()
        val currentUrl = webView.url.orEmpty()
        return urls.firstOrNull { currentUrl.startsWith(it) }
            ?: urls.getOrElse(currentBaseUrlIndex) { BuildConfig.BASE_URL }
    }

    private fun availableBaseUrls(): List<String> {
        if (resolvedBaseUrls.isNotEmpty()) {
            return resolvedBaseUrls
        }

        return orderedBaseUrls(listOf(BuildConfig.LOCAL_BASE_URL, BuildConfig.BASE_URL))
    }

    private fun orderedBaseUrls(urls: List<String>): List<String> {
        return urls
            .map { it.trim() }
            .filter { it.isNotEmpty() }
            .mapNotNull { normalizeBaseUrl(it) }
            .distinct()
    }

    private fun normalizeBaseUrl(url: String): String? {
        val trimmed = url.trim()
        val uri = Uri.parse(trimmed)
        val isHttps = uri.scheme.equals("https", ignoreCase = true)
        val isOfficeLanHttp = uri.scheme.equals("http", ignoreCase = true)
            && uri.host == "172.16.1.42"
        if ((!isHttps && !isOfficeLanHttp) || uri.host.isNullOrBlank()) {
            return null
        }

        return if (trimmed.endsWith('/')) trimmed else "$trimmed/"
    }

    private fun fetchServerConfiguredUrls(seedUrls: List<String>): List<String>? {
        for (base in seedUrls) {
            val endpoint = base.trimEnd('/') + "/modules/settings/access_urls_public.php"
            try {
                val connection = (URL(endpoint).openConnection() as HttpURLConnection).apply {
                    requestMethod = "GET"
                    connectTimeout = 1500
                    readTimeout = 1500
                    useCaches = false
                }

                val responseCode = connection.responseCode
                if (responseCode != HttpURLConnection.HTTP_OK) {
                    connection.disconnect()
                    continue
                }

                val body = connection.inputStream.bufferedReader().use { it.readText() }
                connection.disconnect()

                val remoteUrls = parseUrlsFromConfigResponse(body)
                if (remoteUrls.isNotEmpty()) {
                    return orderedBaseUrls(seedUrls + remoteUrls)
                }
            } catch (_: Exception) {
                // Try the next candidate base URL.
            }
        }

        return null
    }

    private fun parseUrlsFromConfigResponse(body: String): List<String> {
        return try {
            val json = JSONObject(body)
            val urlsArray = json.optJSONArray("urls") ?: return emptyList()
            buildList {
                for (i in 0 until urlsArray.length()) {
                    val value = urlsArray.optString(i, "").trim()
                    if (value.isNotEmpty()) {
                        add(value)
                    }
                }
            }
        } catch (_: Exception) {
            emptyList()
        }
    }

    private fun clearLegacyServerSettings() {
        deleteSharedPreferences("server_settings")
    }

    private fun createImageUri(): Uri? {
        return try {
            val imagesDir = File(cacheDir, "images").apply {
                if (!exists()) {
                    mkdirs()
                }
            }
            val imageFile = File.createTempFile("capture_", ".jpg", imagesDir)
            FileProvider.getUriForFile(this, "${applicationContext.packageName}.fileprovider", imageFile)
        } catch (_: IOException) {
            null
        }
    }

    override fun onBackPressed() {
        if (webView.canGoBack()) {
            webView.goBack()
        } else {
            super.onBackPressed()
        }
    }

    override fun onSaveInstanceState(outState: Bundle) {
        super.onSaveInstanceState(outState)
        webView.saveState(outState)
    }

    override fun onRestoreInstanceState(savedInstanceState: Bundle) {
        super.onRestoreInstanceState(savedInstanceState)
        webView.restoreState(savedInstanceState)
    }

    override fun onCreateOptionsMenu(menu: Menu?): Boolean {
        menuInflater.inflate(R.menu.main_menu, menu)
        return true
    }

    override fun onOptionsItemSelected(item: MenuItem): Boolean {
        return when (item.itemId) {
            R.id.menu_refresh -> {
                webView.reload()
                true
            }
            R.id.menu_scan_qr -> {
                launchQrScanner()
                true
            }
            R.id.menu_sms_gateway -> {
                enableSmsGateway()
                true
            }
            else -> super.onOptionsItemSelected(item)
        }
    }

    private fun hasSmsPermission(): Boolean =
        ContextCompat.checkSelfPermission(this, Manifest.permission.SEND_SMS) == PackageManager.PERMISSION_GRANTED

    private fun enableSmsGateway() {
        if (hasSmsPermission()) {
            startSmsGateway()
            return
        }
        val permissions = mutableListOf(Manifest.permission.SEND_SMS)
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            permissions.add(Manifest.permission.POST_NOTIFICATIONS)
        }
        smsGatewayPermissionLauncher.launch(permissions.toTypedArray())
    }

    private fun startSmsGateway() {
        val intent = Intent(this, SmsGatewayService::class.java).putExtra(SmsGatewayService.EXTRA_BASE_URL, currentBaseUrl())
        ContextCompat.startForegroundService(this, intent)
        Toast.makeText(this, "UASPMS SMS Gateway started. Keep this phone online.", Toast.LENGTH_LONG).show()
    }

    private fun launchQrScanner() {
        startActivity(Intent(this, QRScannerActivity::class.java).apply {
            putExtra("BASE_URL", currentBaseUrl())
        })
    }

}
