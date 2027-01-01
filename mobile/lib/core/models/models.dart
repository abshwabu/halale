class ServerPermissions {
  const ServerPermissions({
    required this.canBrowseSeekers,
    required this.canSendProposals,
    required this.canLinkWali,
    required this.canRequestImam,
    required this.canVerifyAsWali,
    required this.canSuperviseProposals,
    required this.canFileReports,
  });

  final bool canBrowseSeekers;
  final bool canSendProposals;
  final bool canLinkWali;
  final bool canRequestImam;
  final bool canVerifyAsWali;
  final bool canSuperviseProposals;
  final bool canFileReports;

  factory ServerPermissions.fromJson(Map<String, dynamic> json) {
    return ServerPermissions(
      canBrowseSeekers: json['can_browse_seekers'] == true,
      canSendProposals: json['can_send_proposals'] == true,
      canLinkWali: json['can_link_wali'] == true,
      canRequestImam: json['can_request_imam'] == true,
      canVerifyAsWali: json['can_verify_as_wali'] == true,
      canSuperviseProposals: json['can_supervise_proposals'] == true,
      canFileReports: json['can_file_reports'] == true,
    );
  }
}

class UserCapabilities {
  const UserCapabilities({
    required this.userId,
    required this.role,
    required this.gender,
    required this.phoneVerified,
    required this.identityVerified,
    required this.hasVerifiedWali,
    required this.permissions,
  });

  final int userId;
  final String role;
  final String? gender;
  final bool phoneVerified;
  final bool identityVerified;
  final bool hasVerifiedWali;
  final ServerPermissions permissions;

  factory UserCapabilities.fromJson(Map<String, dynamic> json) {
    return UserCapabilities(
      userId: json['user_id'] as int,
      role: (json['role'] ?? 'seeker').toString(),
      gender: json['gender']?.toString(),
      phoneVerified: json['phone_verified'] == true,
      identityVerified: json['identity_verified'] == true,
      hasVerifiedWali: json['has_verified_wali'] == true,
      permissions: ServerPermissions.fromJson(
        Map<String, dynamic>.from(json['permissions'] as Map? ?? const {}),
      ),
    );
  }
}

class SeekerProfileSummary {
  const SeekerProfileSummary({
    required this.id,
    required this.name,
    required this.gender,
    required this.hasWali,
    required this.maritalStatus,
    required this.existingMarriagesCount,
    required this.city,
    required this.education,
    required this.photosHidden,
    required this.photoCount,
    this.compatibilityScore,
    this.compatibilityReasons = const [],
  });

  final int id;
  final String name;
  final String? gender;
  final bool hasWali;
  final String? maritalStatus;
  final int existingMarriagesCount;
  final String? city;
  final String? education;
  final bool photosHidden;
  final int photoCount;
  final int? compatibilityScore;
  final List<String> compatibilityReasons;

  factory SeekerProfileSummary.fromJson(Map<String, dynamic> json) {
    final profile = Map<String, dynamic>.from(json['profile'] as Map? ?? const {});
    final compat = Map<String, dynamic>.from(json['compatibility'] as Map? ?? const {});
    return SeekerProfileSummary(
      id: json['id'] as int,
      name: (json['name'] ?? '').toString(),
      gender: json['gender']?.toString(),
      hasWali: json['has_wali'] == true,
      maritalStatus: json['marital_status']?.toString(),
      existingMarriagesCount: (json['existing_marriages_count'] as num?)?.toInt() ?? 0,
      city: profile['city']?.toString(),
      education: profile['education']?.toString(),
      photosHidden: json['photos_hidden'] != false,
      photoCount: (json['photo_count'] as num?)?.toInt() ?? 0,
      compatibilityScore: (compat['score'] as num?)?.toInt(),
      compatibilityReasons: List<String>.from(compat['reasons'] as List? ?? const []),
    );
  }
}

class CompatibleMatchesResponse {
  const CompatibleMatchesResponse({
    required this.matches,
    required this.setupComplete,
  });

  final List<SeekerProfileSummary> matches;
  final bool setupComplete;
}

class ProposalModel {
  const ProposalModel({
    required this.id,
    required this.requesterId,
    required this.recipientId,
    required this.waliId,
    required this.state,
    required this.intentStatement,
    required this.allowedActions,
    this.closeReason,
  });

  final int id;
  final int requesterId;
  final int recipientId;
  final int waliId;
  final String state;
  final String intentStatement;
  final List<String> allowedActions;
  final String? closeReason;

  bool allows(String action) => allowedActions.contains(action);

  factory ProposalModel.fromJson(Map<String, dynamic> json) {
    return ProposalModel(
      id: json['id'] as int,
      requesterId: json['requester_id'] as int,
      recipientId: json['recipient_id'] as int,
      waliId: json['wali_id'] as int,
      state: (json['state'] ?? 'requested').toString(),
      intentStatement: (json['intent_statement'] ?? '').toString(),
      allowedActions: List<String>.from(json['allowed_actions'] as List? ?? const []),
      closeReason: json['close_reason']?.toString(),
    );
  }
}

class ChatMessageModel {
  const ChatMessageModel({
    required this.id,
    required this.senderId,
    required this.body,
    required this.status,
    required this.holdReasons,
    required this.createdAt,
  });

  final int id;
  final int senderId;
  final String body;
  final String status;
  final List<String> holdReasons;
  final String createdAt;

  factory ChatMessageModel.fromJson(Map<String, dynamic> json) {
    return ChatMessageModel(
      id: json['id'] as int,
      senderId: json['sender_id'] as int,
      body: (json['body'] ?? '').toString(),
      status: (json['status'] ?? 'delivered').toString(),
      holdReasons: List<String>.from(json['hold_reasons'] as List? ?? const []),
      createdAt: (json['created_at'] ?? '').toString(),
    );
  }
}
