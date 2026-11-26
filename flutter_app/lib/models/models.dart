import 'package:easy_localization/easy_localization.dart';

int _toInt(dynamic v) {
  if (v == null) return 0;
  if (v is int) return v;
  return int.tryParse(v.toString()) ?? 0;
}

class UserModel {
  final int id;
  final String username;
  final String fullName;
  final String role;
  final String? subscriptionTier;
  final String? subscriptionUntil;
  final String? trialClaimedAt;
  final int? trialDaysLeft;
  final bool? canClaimTrial;
  final bool? hasProAccess;
  final String? businessName;
  final String? avatarUrl;
  final bool geminiKeySet;
  final Map<String, dynamic>? aiUsage;

  UserModel({
    required this.id,
    required this.username,
    required this.fullName,
    required this.role,
    this.subscriptionTier,
    this.subscriptionUntil,
    this.trialClaimedAt,
    this.trialDaysLeft,
    this.canClaimTrial,
    this.hasProAccess,
    this.businessName,
    this.avatarUrl,
    this.geminiKeySet = false,
    this.aiUsage,
  });

  factory UserModel.fromJson(Map<String, dynamic> json) {
    return UserModel(
      id: json['id'] is int ? json['id'] : int.tryParse(json['id']?.toString() ?? '') ?? 0,
      username: json['username'] ?? '',
      fullName: json['full_name'] ?? json['username'] ?? '',
      role: json['role'] ?? 'operator',
      subscriptionTier: json['subscription_tier'],
      subscriptionUntil: json['subscription_until'],
      trialClaimedAt: json['trial_claimed_at'],
      trialDaysLeft: json['trial_days_left'] != null ? _toInt(json['trial_days_left']) : null,
      canClaimTrial: json['can_claim_trial'] == true,
      hasProAccess: json['has_pro_access'] == true,
      businessName: json['business_name'],
      avatarUrl: json['avatar_url'],
      geminiKeySet: json['gemini_key_set'] == true,
      aiUsage: json['ai_usage'] is Map ? Map<String, dynamic>.from(json['ai_usage']) : null,
    );
  }

  Map<String, dynamic> toJson() => {
    'id': id,
    'username': username,
    'full_name': fullName,
    'role': role,
    'subscription_tier': subscriptionTier,
    'subscription_until': subscriptionUntil,
    'trial_claimed_at': trialClaimedAt,
    'trial_days_left': trialDaysLeft,
    'can_claim_trial': canClaimTrial,
    'has_pro_access': hasProAccess,
    'business_name': businessName,
    'avatar_url': avatarUrl,
    'gemini_key_set': geminiKeySet,
    'ai_usage': aiUsage,
  };

  UserModel copyWith({
    int? id,
    String? username,
    String? fullName,
    String? role,
    String? subscriptionTier,
    String? subscriptionUntil,
    String? trialClaimedAt,
    int? trialDaysLeft,
    bool? canClaimTrial,
    bool? hasProAccess,
    String? businessName,
    String? avatarUrl,
    bool? geminiKeySet,
    Map<String, dynamic>? aiUsage,
  }) {
    return UserModel(
      id: id ?? this.id,
      username: username ?? this.username,
      fullName: fullName ?? this.fullName,
      role: role ?? this.role,
      subscriptionTier: subscriptionTier ?? this.subscriptionTier,
      subscriptionUntil: subscriptionUntil ?? this.subscriptionUntil,
      trialClaimedAt: trialClaimedAt ?? this.trialClaimedAt,
      trialDaysLeft: trialDaysLeft ?? this.trialDaysLeft,
      canClaimTrial: canClaimTrial ?? this.canClaimTrial,
      hasProAccess: hasProAccess ?? this.hasProAccess,
      businessName: businessName ?? this.businessName,
      avatarUrl: avatarUrl ?? this.avatarUrl,
      geminiKeySet: geminiKeySet ?? this.geminiKeySet,
      aiUsage: aiUsage ?? this.aiUsage,
    );
  }

  String getRoleLabel() {
    if (role == 'superadmin') return 'plans.superadmin_lifetime'.tr();
    if (role == 'operator') return 'users.role_operator'.tr();
    final tier = subscriptionTier ?? 'demo';
    if (tier == 'lifetime') return 'plans.lifetime'.tr();
    if (tier == 'pro') {
      if (trialClaimedAt != null && trialDaysLeft != null) {
        return 'plans.pro_trial'.tr(args: ['$trialDaysLeft']);
      }
      return 'plans.pro'.tr();
    }
    return 'plans.free'.tr();
  }
}

class DeviceModel {
  final int id;
  final String deviceCode;
  final String name;
  final String? phoneNumber;
  final String? prettyPhone;
  final String status;
  final String? updatedAt;
  final String? lastSeenAt;
  final String? gatewayStatusNote;
  final int activeReplies;
  final int messageCount;
  final String? ownerName;
  final String? ownerUsername;
  final String? notes;

  DeviceModel({
    required this.id,
    required this.deviceCode,
    required this.name,
    this.phoneNumber,
    this.prettyPhone,
    required this.status,
    this.updatedAt,
    this.lastSeenAt,
    this.gatewayStatusNote,
    this.activeReplies = 0,
    this.messageCount = 0,
    this.ownerName,
    this.ownerUsername,
    this.notes,
  });

  factory DeviceModel.fromJson(Map<String, dynamic> json) {
    return DeviceModel(
      id: json['id'] is int ? json['id'] : int.tryParse(json['id'].toString()) ?? 0,
      deviceCode: json['device_code'] ?? '',
      name: json['name'] ?? '',
      phoneNumber: json['phone_number'],
      prettyPhone: json['pretty_phone'],
      status: json['status'] ?? 'disconnected',
      updatedAt: json['updated_at'],
      lastSeenAt: json['last_seen_at'],
      gatewayStatusNote: json['gateway_status_note'],
      activeReplies: json['active_replies'] is int ? json['active_replies'] : int.tryParse(json['active_replies']?.toString() ?? '0') ?? 0,
      messageCount: json['message_count'] is int ? json['message_count'] : int.tryParse(json['message_count']?.toString() ?? '0') ?? 0,
      ownerName: json['owner_name'],
      ownerUsername: json['owner_username'],
      notes: json['notes'],
    );
  }
}

class ContactModel {
  final int id;
  final String phoneNumber;
  final String? prettyPhone;
  final String displayName;
  final String? category;
  final bool isBlacklisted;
  final String? source;
  final String? deviceName;
  final String? dibuatOleh;
  final String? createdAt;

  ContactModel({
    required this.id,
    required this.phoneNumber,
    this.prettyPhone,
    required this.displayName,
    this.category,
    this.isBlacklisted = false,
    this.source,
    this.deviceName,
    this.dibuatOleh,
    this.createdAt,
  });

  factory ContactModel.fromJson(Map<String, dynamic> json) {
    return ContactModel(
      id: json['id'] is int ? json['id'] : int.tryParse(json['id'].toString()) ?? 0,
      phoneNumber: json['phone_number'] ?? '',
      prettyPhone: json['pretty_phone'],
      displayName: (json['display_name'] != null && json['display_name'].toString().isNotEmpty && json['name_is_fallback'] != true)
          ? json['display_name']
          : (json['name_is_fallback'] == true ? 'No Name' : (json['display_name'] ?? 'No Name')),
      category: json['category'],
      isBlacklisted: json['is_blacklisted'] == 1 || json['is_blacklisted'] == true,
      source: json['source'],
      deviceName: json['device_name'],
      dibuatOleh: json['dibuat_oleh'],
      createdAt: json['created_at'],
    );
  }
}

int _asInt(dynamic v) => v is int ? v : int.tryParse(v?.toString() ?? '') ?? 0;

class BlastCampaignModel {
  final int id;
  final String name;
  final String deviceCode;
  final String message;
  final String status;
  final int totalContacts;
  final int sentCount;
  final int failedCount;
  final int pendingCount;
  final int cancelledCount;
  final int replyCount;
  final int delayMinSec;
  final int delayMaxSec;
  final String? createdAt;
  final String? startAt;
  final String? createdBy;
  final String recurrenceType;

  BlastCampaignModel({
    required this.id,
    required this.name,
    required this.deviceCode,
    required this.message,
    required this.status,
    required this.totalContacts,
    required this.sentCount,
    required this.failedCount,
    this.pendingCount = 0,
    this.cancelledCount = 0,
    this.replyCount = 0,
    this.delayMinSec = 0,
    this.delayMaxSec = 0,
    this.createdAt,
    this.startAt,
    this.createdBy,
    this.recurrenceType = 'once',
  });

  /// Status tampilan, sama dengan campaignState() di blast.js.
  String get stateLabel {
    if (status == 'cancelled') return 'Dihentikan';
    if (pendingCount == 0) return 'Selesai';
    final start = startAt == null ? null : DateTime.tryParse(startAt!.replaceFirst(' ', 'T'));
    if (start != null && start.isAfter(DateTime.now())) return 'Terjadwal';
    return 'Berjalan';
  }

  factory BlastCampaignModel.fromJson(Map<String, dynamic> json) {
    return BlastCampaignModel(
      id: _asInt(json['id']),
      name: json['name'] ?? 'Broadcast',
      deviceCode: json['device_code'] ?? '',
      message: json['message'] ?? '',
      status: json['status'] ?? 'pending',
      totalContacts: _asInt(json['total_contacts']),
      sentCount: _asInt(json['sent_count']),
      failedCount: _asInt(json['failed_count']),
      pendingCount: _asInt(json['pending_count']),
      cancelledCount: _asInt(json['cancelled_count']),
      replyCount: _asInt(json['reply_count']),
      delayMinSec: _asInt(json['delay_min_sec']),
      delayMaxSec: _asInt(json['delay_max_sec']),
      createdAt: json['created_at'],
      startAt: json['start_at'],
      createdBy: json['dibuat_oleh'],
      recurrenceType: json['recurrence_type'] ?? 'once',
    );
  }
}

class BotRuleModel {
  final int id;
  final String keyword;
  final String replyText;
  final String matchType;
  final bool isActive;
  final String? deviceName;
  // 'ai' untuk rule AI per device, 'manual' untuk rule kata kunci biasa.
  final String kind;
  final String deviceState;

  BotRuleModel({
    required this.id,
    required this.keyword,
    required this.replyText,
    required this.matchType,
    required this.isActive,
    this.deviceName,
    this.kind = 'manual',
    this.deviceState = '',
  });

  factory BotRuleModel.fromJson(Map<String, dynamic> json) {
    final isAi = json['kind'] == 'ai';
    return BotRuleModel(
      id: json['id'] is int ? json['id'] : int.tryParse(json['id'].toString()) ?? 0,
      keyword: json['keyword'] ?? (isAi ? 'AI' : ''),
      replyText: json['reply_text'] ?? json['text'] ?? '',
      matchType: json['match_type'] ?? (isAi ? 'ai' : 'contains'),
      isActive: json['is_active'] == 1 || json['is_active'] == true,
      deviceName: json['device_name'],
      kind: json['kind'] ?? 'manual',
      deviceState: json['device_state'] ?? '',
    );
  }
}

class BotRulePage {
  final List<BotRuleModel> items;
  final int total;
  const BotRulePage({required this.items, required this.total});
}

class HomeOverviewSection {
  final int total;
  final int online;
  final int offline;
  final int deleted;
  final bool attention;

  HomeOverviewSection({
    required this.total,
    required this.online,
    required this.offline,
    required this.deleted,
    required this.attention,
  });

  factory HomeOverviewSection.fromJson(Map<String, dynamic> json) {
    return HomeOverviewSection(
      total: _toInt(json['total']),
      online: _toInt(json['online']),
      offline: _toInt(json['offline']),
      deleted: _toInt(json['deleted']),
      attention: json['attention'] ?? false,
    );
  }
}

class HomeSenderSection {
  final int sentToday;
  final int queued;
  final int failedToday;
  final bool attention;

  HomeSenderSection({
    required this.sentToday,
    required this.queued,
    required this.failedToday,
    required this.attention,
  });

  factory HomeSenderSection.fromJson(Map<String, dynamic> json) {
    return HomeSenderSection(
      sentToday: _toInt(json['sent_today']),
      queued: _toInt(json['queued']),
      failedToday: _toInt(json['failed_today']),
      attention: json['attention'] ?? false,
    );
  }
}

class HomeBlastSection {
  final int running;
  final int pending;
  final String? nextAt;
  final int sent;
  final int failed;
  final bool attention;

  HomeBlastSection({
    required this.running,
    required this.pending,
    this.nextAt,
    required this.sent,
    required this.failed,
    required this.attention,
  });

  factory HomeBlastSection.fromJson(Map<String, dynamic> json) {
    return HomeBlastSection(
      running: _toInt(json['running']),
      pending: _toInt(json['pending']),
      nextAt: json['next_at'],
      sent: _toInt(json['sent']),
      failed: _toInt(json['failed']),
      attention: json['attention'] ?? false,
    );
  }
}

class HomeAntreanSection {
  final int pending;
  final int failed;
  final int sentToday;
  final bool attention;

  HomeAntreanSection({
    required this.pending,
    required this.failed,
    required this.sentToday,
    required this.attention,
  });

  factory HomeAntreanSection.fromJson(Map<String, dynamic> json) {
    return HomeAntreanSection(
      pending: _toInt(json['pending']),
      failed: _toInt(json['failed']),
      sentToday: _toInt(json['sent_today']),
      attention: json['attention'] ?? false,
    );
  }
}

class HomeBotSection {
  final int rulesActive;
  final int repliesToday;
  final bool attention;

  HomeBotSection({
    required this.rulesActive,
    required this.repliesToday,
    required this.attention,
  });

  factory HomeBotSection.fromJson(Map<String, dynamic> json) {
    return HomeBotSection(
      rulesActive: _toInt(json['rules_active']),
      repliesToday: _toInt(json['replies_today']),
      attention: json['attention'] ?? false,
    );
  }
}

class HomeContactsSection {
  final int total;
  final int blacklisted;
  final bool attention;

  HomeContactsSection({
    required this.total,
    required this.blacklisted,
    required this.attention,
  });

  factory HomeContactsSection.fromJson(Map<String, dynamic> json) {
    return HomeContactsSection(
      total: _toInt(json['total']),
      blacklisted: _toInt(json['blacklisted']),
      attention: json['attention'] ?? false,
    );
  }
}

class HomeTemplateSection {
  final int total;
  final int active;
  final bool attention;

  HomeTemplateSection({
    required this.total,
    required this.active,
    required this.attention,
  });

  factory HomeTemplateSection.fromJson(Map<String, dynamic> json) {
    return HomeTemplateSection(
      total: _toInt(json['total']),
      active: _toInt(json['active']),
      attention: json['attention'] ?? false,
    );
  }
}

class HomeOverview {
  final HomeOverviewSection devices;
  final HomeSenderSection sender;
  final HomeBlastSection blast;
  final HomeAntreanSection antrean;
  final HomeBotSection bot;
  final HomeContactsSection contacts;
  final HomeTemplateSection template;

  HomeOverview({
    required this.devices,
    required this.sender,
    required this.blast,
    required this.antrean,
    required this.bot,
    required this.contacts,
    required this.template,
  });

  factory HomeOverview.fromJson(Map<String, dynamic> json) {
    return HomeOverview(
      devices: HomeOverviewSection.fromJson(json['devices'] ?? {}),
      sender: HomeSenderSection.fromJson(json['sender'] ?? {}),
      blast: HomeBlastSection.fromJson(json['blast'] ?? {}),
      antrean: HomeAntreanSection.fromJson(json['antrean'] ?? {}),
      bot: HomeBotSection.fromJson(json['bot'] ?? {}),
      contacts: HomeContactsSection.fromJson(json['contacts'] ?? {}),
      template: HomeTemplateSection.fromJson(json['template'] ?? {}),
    );
  }
}
