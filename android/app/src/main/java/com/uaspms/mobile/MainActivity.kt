package com.uaspms.mobile

import android.annotation.SuppressLint
import android.Manifest
import android.content.Intent
import android.app.DownloadManager
import android.content.Context
import android.content.pm.PackageManager
import android.database.Cursor
import android.os.Environment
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
import android.webkit.CookieManager
import android.util.Log
import android.widget.Toast
import android.widget.Button
import android.widget.TextView
import androidx.activity.result.ActivityResultLauncher
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.FileProvider
import androidx.core.content.ContextCompat
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
import com.google.android.material.floatingactionbutton.FloatingActionButton
import com.google.firebase.FirebaseApp
import com.google.firebase.messaging.FirebaseMessaging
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
    private lateinit var connectionError: View
    private lateinit var connectionErrorMessage: TextView
    private lateinit var retryButton: Button
    private var filePathCallback: ValueCallback<Array<Uri>>? = null
    private var cameraImageUri: Uri? = null
    private var currentBaseUrlIndex = 0
    private var resolvedBaseUrls: List<String> = emptyList()
    private var mainFrameLoadFailed = false
    private var pushConfigured = false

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
        connectionError = findViewById(R.id.connectionError)
        connectionErrorMessage = findViewById(R.id.connectionErrorMessage)
        retryButton = findViewById(R.id.retryConnectionButton)
        pushConfigured = configureFirebase()
        if (pushConfigured) {
            UaspmsMessagingService.ensureNotificationChannel(this)
        }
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
        retryButton.setOnClickListener {
            connectionError.visibility = View.GONE
            swipeRefreshLayout.isRefreshing = true
            loadHome()
        }

        webView.setDownloadListener { url, userAgent, contentDisposition, mimeType, _ ->
            downloadFile(url, userAgent, contentDisposition, mimeType)
        }

        if (savedInstanceState == null) {
            val scanUrl = intent.getStringExtra("SCAN_URL")
            if (scanUrl != null) {
                webView.loadUrl(scanUrl)
            } else {
                loadHome(intent.getStringExtra(EXTRA_APP_PATH), intent.getStringExtra(EXTRA_SHORTCUT_ACTION))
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

            override fun onPageStarted(view: WebView?, url: String?, favicon: android.graphics.Bitmap?) {
                super.onPageStarted(view, url, favicon)
                mainFrameLoadFailed = false
                connectionError.visibility = View.GONE
            }

            override fun onPageFinished(view: WebView?, url: String?) {
                super.onPageFinished(view, url)
                swipeRefreshLayout.isRefreshing = false
                if (!mainFrameLoadFailed) {
                    connectionError.visibility = View.GONE
                }
                if (url != null) {
                    registerPushTokenForCurrentUser(url)
                }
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
                    mainFrameLoadFailed = true
                    showConnectionError()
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
            override fun onConsoleMessage(consoleMessage: android.webkit.ConsoleMessage?): Boolean {
                val message = consoleMessage?.message().orEmpty()
                if (message.startsWith("UASPMS_PUSH:")) {
                    Log.i(TAG, message)
                    return true
                }
                return super.onConsoleMessage(consoleMessage)
            }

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
                        val horizontalDistance = minOf(view.x, maxX - view.x)
                        val verticalDistance = minOf(view.y, maxY - view.y)
                        val animation = view.animate()
                            .setDuration(180L)
                            .setInterpolator(android.view.animation.DecelerateInterpolator())
                        if (horizontalDistance <= verticalDistance) {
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

    private fun loadHome(path: String? = null, shortcutAction: String? = null) {
        val fallbackUrls = orderedBaseUrls(listOf(BuildConfig.LOCAL_BASE_URL, BuildConfig.BASE_URL))

        Thread {
            val syncedUrls = fetchServerConfiguredUrls(fallbackUrls)
            val urlsToUse = syncedUrls ?: fallbackUrls
            runOnUiThread {
                resolvedBaseUrls = urlsToUse
                currentBaseUrlIndex = 0
                val homeUrl = resolvedBaseUrls.getOrElse(0) { BuildConfig.BASE_URL }
                when (shortcutAction) {
                    "scan" -> launchQrScanner()
                    else -> webView.loadUrl(homeUrl + path.orEmpty().trimStart('/'))
                }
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
        connectionError.visibility = View.GONE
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
        val configuredUrls = urls
            .map { it.trim() }
            .filter { it.isNotEmpty() }
            .mapNotNull { normalizeBaseUrl(it) }
            .distinct()
        val localUrl = normalizeBaseUrl(BuildConfig.LOCAL_BASE_URL)
        return (listOfNotNull(localUrl) + configuredUrls).distinct()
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

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        intent.getStringExtra(EXTRA_APP_PATH)?.let { loadHome(it, intent.getStringExtra(EXTRA_SHORTCUT_ACTION)) }
    }

    override fun onResume() {
        super.onResume()
        if (::webView.isInitialized && pushConfigured) {
            registerPushTokenForCurrentUser(webView.url.orEmpty())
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
            R.id.menu_share_download -> {
                shareLatestDownload()
                true
            }
            R.id.menu_push_notifications -> {
                if (!pushConfigured) {
                    Toast.makeText(this, R.string.push_not_configured, Toast.LENGTH_LONG).show()
                } else if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU
                    && ContextCompat.checkSelfPermission(this, Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
                    pushPermissionLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
                } else {
                    registerPushTokenForCurrentUser(webView.url.orEmpty())
                }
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

    private fun showConnectionError() {
        connectionErrorMessage.text = getString(R.string.connection_error_message)
        connectionError.visibility = View.VISIBLE
    }

    private fun downloadFile(url: String, userAgent: String, contentDisposition: String?, mimeType: String?) {
        val base = currentBaseUrl().trimEnd('/') + "/"
        if (!url.startsWith(base, ignoreCase = true)) {
            Toast.makeText(this, R.string.download_blocked, Toast.LENGTH_LONG).show()
            return
        }

        try {
            val filename = android.webkit.URLUtil.guessFileName(url, contentDisposition, mimeType)
            val request = DownloadManager.Request(Uri.parse(url)).apply {
                setTitle(filename)
                setDescription(getString(R.string.download_description))
                setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED)
                setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, filename)
                setMimeType(mimeType ?: "application/octet-stream")
                addRequestHeader("User-Agent", userAgent)
                CookieManager.getInstance().getCookie(url)?.let { addRequestHeader("Cookie", it) }
            }
            val id = getSystemService(DownloadManager::class.java).enqueue(request)
            getSharedPreferences(PREFS_DOWNLOADS, Context.MODE_PRIVATE).edit().putLong(KEY_LATEST_DOWNLOAD, id).apply()
            Toast.makeText(this, getString(R.string.download_started, filename), Toast.LENGTH_SHORT).show()
        } catch (_: Exception) {
            Toast.makeText(this, R.string.download_failed, Toast.LENGTH_LONG).show()
        }
    }

    private fun shareLatestDownload() {
        val id = getSharedPreferences(PREFS_DOWNLOADS, Context.MODE_PRIVATE).getLong(KEY_LATEST_DOWNLOAD, -1L)
        if (id < 0) {
            Toast.makeText(this, R.string.no_download_to_share, Toast.LENGTH_SHORT).show()
            return
        }
        val manager = getSystemService(DownloadManager::class.java)
        val cursor: Cursor = manager.query(DownloadManager.Query().setFilterById(id))
        val status = cursor.use {
            if (it.moveToFirst()) it.getInt(it.getColumnIndexOrThrow(DownloadManager.COLUMN_STATUS)) else -1
        }
        if (status != DownloadManager.STATUS_SUCCESSFUL) {
            Toast.makeText(this, R.string.download_not_ready, Toast.LENGTH_SHORT).show()
            return
        }
        val uri = manager.getUriForDownloadedFile(id) ?: return
        val mime = manager.query(DownloadManager.Query().setFilterById(id)).use {
            if (it.moveToFirst()) it.getString(it.getColumnIndexOrThrow(DownloadManager.COLUMN_MEDIA_TYPE)) else null
        } ?: "application/pdf"
        val shareIntent = Intent(Intent.ACTION_SEND).apply {
            type = mime
            putExtra(Intent.EXTRA_STREAM, uri)
            clipData = android.content.ClipData.newUri(contentResolver, getString(R.string.latest_document), uri)
            addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
        }
        startActivity(Intent.createChooser(shareIntent, getString(R.string.share_document)))
    }

    private fun configureFirebase(): Boolean {
        return try {
            (FirebaseApp.getApps(this).firstOrNull() ?: FirebaseApp.initializeApp(this)) != null
        } catch (exception: Exception) {
            Log.e(TAG, "Firebase Messaging configuration could not be initialized.", exception)
            false
        }
    }

    private fun registerPushTokenForCurrentUser(pageUrl: String) {
        if (!pushConfigured || pageUrl.contains("/auth/login.php", ignoreCase = true)
            || availableBaseUrls().none { pageUrl.startsWith(it) }) {
            return
        }
        FirebaseMessaging.getInstance().token.addOnSuccessListener { token ->
            if (token.isBlank()) {
                Log.w(TAG, "Firebase token retrieval returned an empty token.")
                return@addOnSuccessListener
            }
            Log.i(TAG, "Firebase token acquired (length=${token.length}).")
            val endpoint = JSONObject.quote(currentBaseUrl() + "modules/mobile/push_token.php")
            val tokenValue = JSONObject.quote(token)
            val script = """(function(){var csrf=document.querySelector('meta[name="spams-csrf-token"]');if(!csrf){console.log('UASPMS_PUSH:csrf_meta_missing');return;}var body=new URLSearchParams();body.set('_csrf',csrf.content);body.set('token',$tokenValue);fetch($endpoint,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':csrf.content},body:body.toString()}).then(function(r){return r.text().then(function(t){var ok=false;try{ok=JSON.parse(t).ok===true;}catch(e){}console.log('UASPMS_PUSH:registration_http_'+r.status+'_ok_'+(ok?'yes':'no'));});}).catch(function(){console.log('UASPMS_PUSH:registration_network_error');});})();"""
            webView.evaluateJavascript(script, null)
            requestPushPermission(pageUrl)
        }.addOnFailureListener { exception ->
            Log.w(TAG, "Could not obtain a Firebase Messaging token.", exception)
        }
    }

    private fun requestPushPermission(pageUrl: String) {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.TIRAMISU
            || pageUrl.contains("/auth/login.php", ignoreCase = true)
            || ContextCompat.checkSelfPermission(this, Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED) {
            return
        }
        val preferences = getSharedPreferences(PUSH_PREFS, Context.MODE_PRIVATE)
        if (preferences.getBoolean(KEY_PUSH_PERMISSION_REQUESTED, false)) {
            return
        }
        preferences.edit().putBoolean(KEY_PUSH_PERMISSION_REQUESTED, true).apply()
        pushPermissionLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
    }

    private val pushPermissionLauncher = registerForActivityResult(ActivityResultContracts.RequestPermission()) { }

    companion object {
        const val EXTRA_APP_PATH = "APP_PATH"
        const val EXTRA_SHORTCUT_ACTION = "SHORTCUT_ACTION"
        private const val PREFS_DOWNLOADS = "download_history"
        private const val KEY_LATEST_DOWNLOAD = "latest_download_id"
        private const val PUSH_PREFS = "push_notifications"
        private const val KEY_PUSH_PERMISSION_REQUESTED = "permission_requested"
        private const val TAG = "UASPMSPush"
    }

}
