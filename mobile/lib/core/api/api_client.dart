import 'dart:convert';
import 'package:http/http.dart' as http;
import '../models/models.dart';

class ApiException implements Exception {
  const ApiException({
    required this.statusCode,
    required this.message,
    this.errorCode,
  });

  final int statusCode;
  final String message;
  final String? errorCode;

  @override
  String toString() => 'ApiException($statusCode, $errorCode): $message';
}

/// Typed client for the Laravel Nikah API.
/// Never caches or overrides server-side permission decisions.
class NikahApiClient {
  NikahApiClient({
    required this.baseUrl,
    required this.authToken,
    required this.deviceFingerprint,
    http.Client? httpClient,
  }) : _http = httpClient ?? http.Client();

  final String baseUrl;
  final String authToken;
  final String deviceFingerprint;
  final http.Client _http;

  Map<String, String> get authHeaders => {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'Authorization': 'Bearer $authToken',
        'X-Device-Fingerprint': deviceFingerprint,
      };

  static Future<String> login({
    required String baseUrl,
    required String email,
    required String password,
    required String deviceFingerprint,
    http.Client? httpClient,
  }) async {
    final client = httpClient ?? http.Client();
    final response = await client.post(
      Uri.parse('$baseUrl/api/auth/login'),
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'X-Device-Fingerprint': deviceFingerprint,
      },
      body: jsonEncode({
        'email': email,
        'password': password,
        'device_name': 'flutter-mobile',
        'device_fingerprint': deviceFingerprint,
      }),
    );

    final decoded = response.body.isNotEmpty
        ? Map<String, dynamic>.from(jsonDecode(response.body) as Map)
        : <String, dynamic>{};

    if (response.statusCode >= 200 && response.statusCode < 300) {
      return ((decoded['data'] as Map)['token']).toString();
    }

    throw ApiException(
      statusCode: response.statusCode,
      message: (decoded['message'] ?? 'Login failed').toString(),
      errorCode: decoded['error']?.toString(),
    );
  }

  Future<void> logout() async {
    await _post('/api/auth/logout', const {});
  }

  Future<UserCapabilities> fetchCapabilities() async {
    final json = await _get('/api/me/capabilities');
    return UserCapabilities.fromJson(Map<String, dynamic>.from(json['data'] as Map));
  }

  // --- Security & Attestation ---

  Future<Map<String, dynamic>> requestAttestationChallenge() async {
    final json = await _post('/api/security/attestation/challenge', const {});
    return Map<String, dynamic>.from(json['data'] as Map);
  }

  Future<bool> verifyAttestation({
    required String platform,
    required String nonce,
    required String deviceFingerprint,
    String? integrityToken,
    String? keyId,
    String? attestationObject,
    String? clientDataHash,
  }) async {
    final json = await _post('/api/security/attestation/verify', {
      'platform': platform,
      'nonce': nonce,
      'device_fingerprint': deviceFingerprint,
      if (integrityToken != null) 'integrity_token': integrityToken,
      if (keyId != null) 'key_id': keyId,
      if (attestationObject != null) 'attestation_object': attestationObject,
      if (clientDataHash != null) 'client_data_hash': clientDataHash,
    });
    return (json['data'] as Map?)?['attested'] == true;
  }

  Future<void> reportScreenCaptureEvent({
    required String platform,
    required String eventType,
    required String screenName,
    int? proposalId,
  }) async {
    await _post('/api/security/screen-capture-event', {
      'platform': platform,
      'event_type': eventType,
      'screen_name': screenName,
      if (proposalId != null) 'proposal_id': proposalId,
    });
  }

  // --- Identity & Wali Verification ---

  Future<void> requestPhoneOtp(String phone) async {
    await _post('/api/identity/phone/request-otp', {'phone': phone});
  }

  Future<void> verifyPhoneOtp(String phone, String code) async {
    await _post('/api/identity/phone/verify-otp', {'phone': phone, 'code': code});
  }

  Future<void> verifySeekerNationalId(String nationalIdNumber, {String? providerOtp}) async {
    await _post('/api/identity/national-id', {
      'national_id_number': nationalIdNumber,
      if (providerOtp != null && providerOtp.isNotEmpty) 'provider_otp': providerOtp,
    });
  }

  /// Free local KYC: uploads ID document photo + declared fields to private server storage.
  Future<void> verifyManualIdDocument({
    required String documentType,
    required String nationalIdNumber,
    required String fullName,
    required String dateOfBirth,
    required String frontImagePath,
    bool isWali = false,
  }) async {
    final endpoint = isWali ? '/api/wali/verification/national-id' : '/api/identity/national-id';
    final request = http.MultipartRequest('POST', Uri.parse('$baseUrl$endpoint'))
      ..headers.addAll({
        'Accept': 'application/json',
        'Authorization': 'Bearer $authToken',
        'X-Device-Fingerprint': deviceFingerprint,
      })
      ..fields['document_type'] = documentType
      ..fields['national_id_number'] = nationalIdNumber
      ..fields['full_name'] = fullName
      ..fields['date_of_birth'] = dateOfBirth
      ..files.add(await http.MultipartFile.fromPath('document_front', frontImagePath));

    final streamed = await request.send();
    final response = await http.Response.fromStream(streamed);
    _decodeResponse(response);
  }

  Future<void> submitLivenessSelfie({
    required String selfiePath,
    required String challengeToken,
  }) async {
    final request = http.MultipartRequest('POST', Uri.parse('$baseUrl/api/identity/liveness-selfie'))
      ..headers.addAll({
        'Accept': 'application/json',
        'Authorization': 'Bearer $authToken',
        'X-Device-Fingerprint': deviceFingerprint,
      })
      ..fields['challenge_token'] = challengeToken
      ..files.add(await http.MultipartFile.fromPath('selfie', selfiePath));

    final streamed = await request.send();
    final response = await http.Response.fromStream(streamed);
    _decodeResponse(response);
  }

  Future<void> updateMaritalStatus({
    required String maritalStatus,
    required int existingMarriagesCount,
    List<Map<String, dynamic>>? existingMarriagesDetails,
  }) async {
    await _post('/api/identity/marital-status', {
      'marital_status': maritalStatus,
      'existing_marriages_count': existingMarriagesCount,
      if (existingMarriagesDetails != null) 'existing_marriages_details': existingMarriagesDetails,
    });
  }

  Future<void> submitIdentityForReview() async {
    await _post('/api/identity/submit-for-review', const {});
  }

  Future<void> linkWali({
    required int waliId,
    required String relationship,
    String? familyGroupCode,
  }) async {
    await _post('/api/wali/link', {
      'wali_id': waliId,
      'relationship': relationship,
      if (familyGroupCode != null && familyGroupCode.isNotEmpty) 'family_group_code': familyGroupCode,
      'device_fingerprint': deviceFingerprint,
    });
  }

  Future<void> requestApprovedImam(String reason) async {
    await _post('/api/wali/imam-request', {'reason': reason});
  }

  Future<void> verifyWaliNationalId(String nationalIdNumber) async {
    await _post('/api/wali/verification/national-id', {'national_id_number': nationalIdNumber});
  }

  Future<void> registerWaliDevice() async {
    await _post('/api/wali/verification/device', {'device_fingerprint': deviceFingerprint});
  }

  Future<void> submitWaliForReview() async {
    await _post('/api/wali/verification/submit-for-review', const {});
  }

  // --- Matching Setup ("What I Am" & "What I Want") & Compatible Profiles ---

  Future<Map<String, dynamic>> fetchMatchingSetup() async {
    final json = await _get('/api/matching/me');
    return Map<String, dynamic>.from(json['data'] as Map);
  }

  Future<Map<String, dynamic>> saveMatchingSetup({
    required Map<String, dynamic> aboutMe,
    required Map<String, dynamic> lookingFor,
  }) async {
    final json = await _put('/api/matching/me', {
      'about_me': aboutMe,
      'looking_for': lookingFor,
    });
    return Map<String, dynamic>.from(json['data'] as Map);
  }

  Future<CompatibleMatchesResponse> browseCompatibleMatches({String? city}) async {
    final query = city != null && city.isNotEmpty ? '?city=${Uri.encodeQueryComponent(city)}' : '';
    final json = await _get('/api/seekers$query');
    final items = json['data'] as List? ?? const [];
    final meta = Map<String, dynamic>.from(json['meta'] as Map? ?? const {});
    return CompatibleMatchesResponse(
      matches: items.map((e) => SeekerProfileSummary.fromJson(Map<String, dynamic>.from(e as Map))).toList(),
      setupComplete: meta['matching_setup_complete'] == true,
    );
  }

  Future<List<ProposalModel>> listProposals() async {
    final json = await _get('/api/proposals');
    final items = json['data'] as List? ?? const [];
    return items.map((e) => ProposalModel.fromJson(Map<String, dynamic>.from(e as Map))).toList();
  }

  Future<ProposalModel> createProposal({
    required int recipientId,
    required String intentStatement,
  }) async {
    final json = await _post('/api/proposals', {
      'recipient_id': recipientId,
      'intent_statement': intentStatement,
    });
    return ProposalModel.fromJson(Map<String, dynamic>.from(json['data'] as Map));
  }

  Future<ProposalModel> performProposalAction(int proposalId, String actionSlug, {Map<String, dynamic>? body}) async {
    final json = await _post('/api/proposals/$proposalId/$actionSlug', body ?? const {});
    return ProposalModel.fromJson(Map<String, dynamic>.from(json['data'] as Map));
  }

  Future<void> approvePhotoReleaseBySeeker(int proposalId) async {
    await _post('/api/proposals/$proposalId/photos/approve-seeker', const {});
  }

  Future<void> approvePhotoReleaseByWali(int proposalId) async {
    await _post('/api/proposals/$proposalId/photos/approve-wali', const {});
  }

  Future<List<String>> fetchSignedPhotoUrls(int proposalId, int ownerId) async {
    final json = await _get('/api/proposals/$proposalId/photos/$ownerId');
    final items = json['data'] as List? ?? const [];
    return items.map((e) => (e as Map)['signed_url'].toString()).toList();
  }

  // --- Supervised Group Chat (Text-Only) ---

  Future<Map<String, dynamic>> fetchChatMetadata(int proposalId) async {
    final json = await _get('/api/proposals/$proposalId/chat');
    return Map<String, dynamic>.from(json['data'] as Map);
  }

  Future<void> joinChatAsWali(int proposalId) async {
    await _post('/api/proposals/$proposalId/chat/join', const {});
  }

  Future<List<ChatMessageModel>> fetchChatMessages(int proposalId) async {
    final json = await _get('/api/proposals/$proposalId/chat/messages');
    final items = json['data'] as List? ?? const [];
    return items.map((e) => ChatMessageModel.fromJson(Map<String, dynamic>.from(e as Map))).toList();
  }

  Future<ChatMessageModel> sendChatMessage(int proposalId, String body) async {
    final json = await _post('/api/proposals/$proposalId/chat/messages', {'body': body});
    return ChatMessageModel.fromJson(Map<String, dynamic>.from(json['data'] as Map));
  }

  // --- Reporting ---

  Future<void> fileReport({
    required int reportedUserId,
    required String category,
    required String description,
    int? proposalId,
  }) async {
    await _post('/api/reports', {
      'reported_user_id': reportedUserId,
      'category': category,
      'description': description,
      if (proposalId != null) 'proposal_id': proposalId,
    });
  }

  Future<Map<String, dynamic>> _get(String path) async {
    final response = await _http.get(Uri.parse('$baseUrl$path'), headers: authHeaders);
    return _decodeResponse(response);
  }

  Future<Map<String, dynamic>> _post(String path, Map<String, dynamic> body) async {
    final response = await _http.post(
      Uri.parse('$baseUrl$path'),
      headers: authHeaders,
      body: jsonEncode(body),
    );
    return _decodeResponse(response);
  }

  Future<Map<String, dynamic>> _put(String path, Map<String, dynamic> body) async {
    final response = await _http.put(
      Uri.parse('$baseUrl$path'),
      headers: authHeaders,
      body: jsonEncode(body),
    );
    return _decodeResponse(response);
  }

  Map<String, dynamic> _decodeResponse(http.Response response) {
    final decoded = response.body.isNotEmpty
        ? Map<String, dynamic>.from(jsonDecode(response.body) as Map)
        : <String, dynamic>{};

    if (response.statusCode >= 200 && response.statusCode < 300) {
      return decoded;
    }

    throw ApiException(
      statusCode: response.statusCode,
      message: (decoded['message'] ?? 'Request failed').toString(),
      errorCode: decoded['error']?.toString(),
    );
  }
}
