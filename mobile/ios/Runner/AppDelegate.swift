import CryptoKit
import DeviceCheck
import Flutter
import UIKit

@main
@objc class AppDelegate: FlutterAppDelegate, FlutterStreamHandler {
    private let securityChannelName = "com.nikah.app/security"
    private let screenCaptureChannelName = "com.nikah.app/screen_capture"

    private var captureEventSink: FlutterEventSink?
    private var privacyShieldView: UIVisualEffectView?

    override func application(
        _ application: UIApplication,
        didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?
    ) -> Bool {
        GeneratedPluginRegistrant.register(with: self)

        if let controller = window?.rootViewController as? FlutterViewController {
            let securityChannel = FlutterMethodChannel(
                name: securityChannelName,
                binaryMessenger: controller.binaryMessenger
            )
            securityChannel.setMethodCallHandler { [weak self] call, result in
                self?.handleSecurityCall(call: call, result: result)
            }

            let eventChannel = FlutterEventChannel(
                name: screenCaptureChannelName,
                binaryMessenger: controller.binaryMessenger
            )
            eventChannel.setStreamHandler(self)
        }

        NotificationCenter.default.addObserver(
            self,
            selector: #selector(handleScreenCaptureChanged),
            name: UIScreen.capturedDidChangeNotification,
            object: nil
        )

        NotificationCenter.default.addObserver(
            self,
            selector: #selector(handleScreenshotTaken),
            name: UIApplication.userDidTakeScreenshotNotification,
            object: nil
        )

        updatePrivacyShield(captured: UIScreen.main.isCaptured)

        return super.application(application, didFinishLaunchingWithOptions: launchOptions)
    }

    private func handleSecurityCall(call: FlutterMethodCall, result: @escaping FlutterResult) {
        switch call.method {
        case "isScreenCaptured":
            result(UIScreen.main.isCaptured)

        case "attestAppAttest":
            guard let args = call.arguments as? [String: Any],
                  let nonce = args["nonce"] as? String else {
                result(FlutterError(code: "INVALID_ARGS", message: "Nonce is required for App Attest.", details: nil))
                return
            }
            performAppAttest(nonce: nonce, result: result)

        default:
            result(FlutterMethodNotImplemented)
        }
    }

    private func performAppAttest(nonce: String, result: @escaping FlutterResult) {
        let service = DCAppAttestService.shared
        guard service.isSupported else {
            result(FlutterError(code: "APP_ATTEST_UNSUPPORTED", message: "App Attest is not supported on this device.", details: nil))
            return
        }

        service.generateKey { keyId, error in
            if let error = error {
                result(FlutterError(code: "APP_ATTEST_KEY_ERROR", message: error.localizedDescription, details: nil))
                return
            }
            guard let keyId = keyId else {
                result(FlutterError(code: "APP_ATTEST_KEY_ERROR", message: "Failed to generate App Attest key.", details: nil))
                return
            }

            let clientDataHash = Data(SHA256.hash(data: Data(nonce.utf8)))
            service.attestKey(keyId, clientDataHash: clientDataHash) { attestationObject, attestError in
                if let attestError = attestError {
                    result(FlutterError(code: "APP_ATTEST_ERROR", message: attestError.localizedDescription, details: nil))
                    return
                }
                guard let attestationObject = attestationObject else {
                    result(FlutterError(code: "APP_ATTEST_ERROR", message: "Empty attestation object.", details: nil))
                    return
                }

                result([
                    "key_id": keyId,
                    "attestation_object": attestationObject.base64EncodedString(),
                    "client_data_hash": clientDataHash.base64EncodedString(),
                ])
            }
        }
    }

    @objc private func handleScreenCaptureChanged() {
        let captured = UIScreen.main.isCaptured
        updatePrivacyShield(captured: captured)
        captureEventSink?([
            "event_type": captured ? "screen_recording_started" : "screen_recording_stopped",
            "is_captured": captured,
        ])
    }

    @objc private func handleScreenshotTaken() {
        captureEventSink?([
            "event_type": "screenshot",
            "is_captured": UIScreen.main.isCaptured,
        ])
    }

    private func updatePrivacyShield(captured: Bool) {
        DispatchQueue.main.async { [weak self] in
            guard let self = self, let window = self.window else { return }
            if captured {
                if self.privacyShieldView == nil {
                    let blur = UIVisualEffectView(effect: UIBlurEffect(style: .systemThickMaterialDark))
                    blur.frame = window.bounds
                    blur.autoresizingMask = [.flexibleWidth, .flexibleHeight]
                    window.addSubview(blur)
                    self.privacyShieldView = blur
                }
            } else {
                self.privacyShieldView?.removeFromSuperview()
                self.privacyShieldView = nil
            }
        }
    }

    func onListen(withArguments arguments: Any?, eventSink events: @escaping FlutterEventSink) -> FlutterError? {
        self.captureEventSink = events
        return nil
    }

    func onCancel(withArguments arguments: Any?) -> FlutterError? {
        self.captureEventSink = nil
        return nil
    }
}
