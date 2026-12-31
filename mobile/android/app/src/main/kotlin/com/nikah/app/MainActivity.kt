package com.nikah.app

import android.os.Bundle
import android.view.WindowManager
import com.google.android.play.core.integrity.IntegrityManagerFactory
import com.google.android.play.core.integrity.IntegrityTokenRequest
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

class MainActivity : FlutterActivity() {
    companion object {
        private const val SECURITY_CHANNEL = "com.nikah.app/security"
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        // Unconditionally block screenshots, screen recordings, and app-switcher thumbnails.
        window.addFlags(WindowManager.LayoutParams.FLAG_SECURE)
    }

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)

        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, SECURITY_CHANNEL)
            .setMethodCallHandler { call, result ->
                when (call.method) {
                    "enableSecureFlag" -> {
                        runOnUiThread {
                            window.addFlags(WindowManager.LayoutParams.FLAG_SECURE)
                            result.success(true)
                        }
                    }
                    "isSecureFlagEnabled" -> {
                        val enabled = (window.attributes.flags and WindowManager.LayoutParams.FLAG_SECURE) != 0
                        result.success(enabled)
                    }
                    "requestPlayIntegrityToken" -> {
                        val nonce = call.argument<String>("nonce")
                        val cloudProjectNumber = call.argument<String>("cloudProjectNumber")?.toLongOrNull()

                        if (nonce.isNullOrBlank()) {
                            result.error("INVALID_NONCE", "Server nonce is required for Play Integrity.", null)
                            return@setMethodCallHandler
                        }

                        val builder = IntegrityTokenRequest.builder().setNonce(nonce)
                        if (cloudProjectNumber != null) {
                            builder.setCloudProjectNumber(cloudProjectNumber)
                        }

                        val integrityManager = IntegrityManagerFactory.create(applicationContext)
                        integrityManager.requestIntegrityToken(builder.build())
                            .addOnSuccessListener { response ->
                                result.success(response.token())
                            }
                            .addOnFailureListener { exception ->
                                result.error(
                                    "PLAY_INTEGRITY_ERROR",
                                    exception.localizedMessage ?: "Play Integrity request failed.",
                                    null
                                )
                            }
                    }
                    else -> result.notImplemented()
                }
            }
    }
}
