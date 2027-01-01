import 'package:flutter/material.dart';
import '../../core/api/api_client.dart';
import '../../core/theme/nikah_theme.dart';

/// Clean 2-step form asking "About Me" (what they are) and "What I Want" (preferences),
/// used by the server's mutual compatibility engine.
class MatchingSetupScreen extends StatefulWidget {
  const MatchingSetupScreen({
    super.key,
    required this.apiClient,
  });

  final NikahApiClient apiClient;

  @override
  State<MatchingSetupScreen> createState() => _MatchingSetupScreenState();
}

class _MatchingSetupScreenState extends State<MatchingSetupScreen> {
  int _step = 0; // 0 = About Me, 1 = What I Want
  bool _loading = true;
  bool _saving = false;
  String? _error;

  // About Me
  final _cityCtrl = TextEditingController(text: 'Addis Ababa');
  final _occupationCtrl = TextEditingController();
  String _educationLevel = 'bachelors';
  String _prayerLevel = 'five_daily';
  String _wantsChildren = 'yes';
  String _willingToRelocate = 'open';
  String _marriageTimeline = 'within_6_months';
  final Set<String> _languages = {'amharic', 'english'};

  // Looking For
  RangeValues _ageRange = const RangeValues(22, 34);
  String _minPrayerLevel = 'five_daily';
  String _prefWantsChildren = 'yes';
  bool _acceptsExistingMarriages = false;
  double _minScore = 65;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final data = await widget.apiClient.fetchMatchingSetup();
      final about = Map<String, dynamic>.from(data['about_me'] as Map? ?? const {});
      final pref = Map<String, dynamic>.from(data['looking_for'] as Map? ?? const {});
      if (!mounted) return;
      setState(() {
        _cityCtrl.text = (about['city'] ?? 'Addis Ababa').toString();
        _occupationCtrl.text = (about['occupation'] ?? '').toString();
        _educationLevel = (about['education_level'] ?? 'bachelors').toString();
        _prayerLevel = (about['prayer_level'] ?? 'five_daily').toString();
        _wantsChildren = (about['wants_children'] ?? 'yes').toString();
        _willingToRelocate = (about['willing_to_relocate'] ?? 'open').toString();
        _marriageTimeline = (about['marriage_timeline'] ?? 'within_6_months').toString();
        final langs = List<String>.from(about['languages'] as List? ?? const ['amharic', 'english']);
        _languages
          ..clear()
          ..addAll(langs);

        final minAge = ((pref['min_age'] as num?)?.toDouble() ?? 22).clamp(18.0, 60.0);
        final maxAge = ((pref['max_age'] as num?)?.toDouble() ?? 34).clamp(minAge, 70.0);
        _ageRange = RangeValues(minAge, maxAge);
        _minPrayerLevel = (pref['min_prayer_level'] ?? 'five_daily').toString();
        _prefWantsChildren = (pref['wants_children'] ?? 'yes').toString();
        _acceptsExistingMarriages = pref['accepts_existing_marriages'] == true;
        _minScore = ((pref['min_compatibility_score'] as num?)?.toDouble() ?? 65).clamp(40.0, 95.0);
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _save() async {
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await widget.apiClient.saveMatchingSetup(
        aboutMe: {
          'city': _cityCtrl.text.trim().isEmpty ? 'Addis Ababa' : _cityCtrl.text.trim(),
          'occupation': _occupationCtrl.text.trim(),
          'education_level': _educationLevel,
          'prayer_level': _prayerLevel,
          'wants_children': _wantsChildren,
          'willing_to_relocate': _willingToRelocate,
          'marriage_timeline': _marriageTimeline,
          'languages': _languages.toList(),
        },
        lookingFor: {
          'min_age': _ageRange.start.round(),
          'max_age': _ageRange.end.round(),
          'min_prayer_level': _minPrayerLevel,
          'wants_children': _prefWantsChildren,
          'accepts_existing_marriages': _acceptsExistingMarriages,
          'min_compatibility_score': _minScore.round(),
          'preferred_languages': _languages.toList(),
        },
      );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Compatibility criteria saved!'),
          backgroundColor: NikahColors.primary,
        ),
      );
      Navigator.pop(context, true);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Compatibility Setup')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                Row(
                  children: [
                    _stepTab(0, '1. About Me'),
                    const SizedBox(width: 8),
                    _stepTab(1, '2. What I Want'),
                  ],
                ),
                if (_error != null) ...[
                  const SizedBox(height: 12),
                  Container(
                    padding: const EdgeInsets.all(12),
                    decoration: BoxDecoration(
                      color: NikahColors.dangerSoft,
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Text(_error!, style: const TextStyle(color: NikahColors.danger, fontSize: 13)),
                  ),
                ],
                const SizedBox(height: 16),
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(20),
                    child: _step == 0 ? _aboutMeForm() : _lookingForForm(),
                  ),
                ),
              ],
            ),
    );
  }

  Widget _stepTab(int index, String label) {
    final active = _step == index;
    return Expanded(
      child: GestureDetector(
        onTap: () => setState(() => _step = index),
        child: Container(
          padding: const EdgeInsets.symmetric(vertical: 12),
          decoration: BoxDecoration(
            color: active ? NikahColors.primary : NikahColors.surface,
            borderRadius: BorderRadius.circular(12),
            border: Border.all(color: active ? NikahColors.primary : NikahColors.border),
          ),
          child: Text(
            label,
            textAlign: TextAlign.center,
            style: TextStyle(
              fontSize: 13,
              fontWeight: FontWeight.w600,
              color: active ? NikahColors.onPrimary : NikahColors.textSecondary,
            ),
          ),
        ),
      ),
    );
  }

  Widget _aboutMeForm() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const Text('Tell us about yourself', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
        const SizedBox(height: 16),
        TextField(controller: _cityCtrl, decoration: const InputDecoration(labelText: 'City')),
        const SizedBox(height: 12),
        TextField(controller: _occupationCtrl, decoration: const InputDecoration(labelText: 'Occupation (optional)')),
        const SizedBox(height: 12),
        DropdownButtonFormField<String>(
          value: _prayerLevel,
          decoration: const InputDecoration(labelText: 'Prayer Observance'),
          items: const [
            DropdownMenuItem(value: 'five_daily', child: Text('Five daily prayers')),
            DropdownMenuItem(value: 'mostly', child: Text('Mostly prays daily')),
            DropdownMenuItem(value: 'improving', child: Text('Working on improving')),
          ],
          onChanged: (v) => setState(() => _prayerLevel = v ?? 'five_daily'),
        ),
        const SizedBox(height: 12),
        DropdownButtonFormField<String>(
          value: _educationLevel,
          decoration: const InputDecoration(labelText: 'Education Level'),
          items: const [
            DropdownMenuItem(value: 'high_school', child: Text('High School')),
            DropdownMenuItem(value: 'vocational', child: Text('Vocational')),
            DropdownMenuItem(value: 'bachelors', child: Text("Bachelor's Degree")),
            DropdownMenuItem(value: 'masters', child: Text("Master's Degree")),
            DropdownMenuItem(value: 'doctorate', child: Text('Doctorate')),
            DropdownMenuItem(value: 'islamic_studies', child: Text('Islamic Studies')),
          ],
          onChanged: (v) => setState(() => _educationLevel = v ?? 'bachelors'),
        ),
        const SizedBox(height: 12),
        DropdownButtonFormField<String>(
          value: _marriageTimeline,
          decoration: const InputDecoration(labelText: 'Marriage Timeline'),
          items: const [
            DropdownMenuItem(value: 'within_6_months', child: Text('Within 6 months')),
            DropdownMenuItem(value: 'within_1_year', child: Text('Within 1 year')),
            DropdownMenuItem(value: 'within_2_years', child: Text('Within 2 years')),
          ],
          onChanged: (v) => setState(() => _marriageTimeline = v ?? 'within_6_months'),
        ),
        const SizedBox(height: 12),
        DropdownButtonFormField<String>(
          value: _wantsChildren,
          decoration: const InputDecoration(labelText: 'Wants Children'),
          items: const [
            DropdownMenuItem(value: 'yes', child: Text('Yes')),
            DropdownMenuItem(value: 'open', child: Text('Open / Flexible')),
            DropdownMenuItem(value: 'no', child: Text('No')),
          ],
          onChanged: (v) => setState(() => _wantsChildren = v ?? 'yes'),
        ),
        const SizedBox(height: 12),
        DropdownButtonFormField<String>(
          value: _willingToRelocate,
          decoration: const InputDecoration(labelText: 'Willing to Relocate'),
          items: const [
            DropdownMenuItem(value: 'yes', child: Text('Yes')),
            DropdownMenuItem(value: 'open', child: Text('Open to discuss')),
            DropdownMenuItem(value: 'no', child: Text('No')),
          ],
          onChanged: (v) => setState(() => _willingToRelocate = v ?? 'open'),
        ),
        const SizedBox(height: 12),
        const Text('Languages', style: TextStyle(fontSize: 13, color: NikahColors.textSecondary)),
        const SizedBox(height: 8),
        Wrap(
          spacing: 8,
          children: ['amharic', 'afaan_oromo', 'arabic', 'english'].map((lang) {
            final selected = _languages.contains(lang);
            return FilterChip(
              label: Text(lang.replaceAll('_', ' ')),
              selected: selected,
              selectedColor: NikahColors.primarySoft,
              onSelected: (v) => setState(() {
                if (v) {
                  _languages.add(lang);
                } else if (_languages.length > 1) {
                  _languages.remove(lang);
                }
              }),
            );
          }).toList(),
        ),
        const SizedBox(height: 20),
        FilledButton(
          onPressed: () => setState(() => _step = 1),
          child: const Text('Next: What I Want'),
        ),
      ],
    );
  }

  Widget _lookingForForm() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const Text('What you are looking for', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
        const SizedBox(height: 4),
        const Text(
          'We only show people who match your criteria AND whose criteria you match.',
          style: TextStyle(fontSize: 13, color: NikahColors.textSecondary),
        ),
        const SizedBox(height: 16),
        Text(
          'Preferred Age: ${_ageRange.start.round()} – ${_ageRange.end.round()} years',
          style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w500),
        ),
        RangeSlider(
          values: _ageRange,
          min: 18,
          max: 70,
          divisions: 52,
          activeColor: NikahColors.primary,
          onChanged: (v) => setState(() => _ageRange = v),
        ),
        const SizedBox(height: 12),
        DropdownButtonFormField<String>(
          value: _minPrayerLevel,
          decoration: const InputDecoration(labelText: 'Minimum Prayer Observance'),
          items: const [
            DropdownMenuItem(value: 'five_daily', child: Text('Five daily prayers')),
            DropdownMenuItem(value: 'mostly', child: Text('Mostly prays daily')),
            DropdownMenuItem(value: 'improving', child: Text('Any / Improving')),
          ],
          onChanged: (v) => setState(() => _minPrayerLevel = v ?? 'five_daily'),
        ),
        const SizedBox(height: 12),
        DropdownButtonFormField<String>(
          value: _prefWantsChildren,
          decoration: const InputDecoration(labelText: 'Partner Wants Children'),
          items: const [
            DropdownMenuItem(value: 'yes', child: Text('Yes')),
            DropdownMenuItem(value: 'open', child: Text('Open / Flexible')),
            DropdownMenuItem(value: 'no', child: Text('No')),
          ],
          onChanged: (v) => setState(() => _prefWantsChildren = v ?? 'open'),
        ),
        const SizedBox(height: 8),
        SwitchListTile(
          contentPadding: EdgeInsets.zero,
          title: const Text('Open to partner with existing marriage(s)', style: TextStyle(fontSize: 14)),
          value: _acceptsExistingMarriages,
          activeColor: NikahColors.primary,
          onChanged: (v) => setState(() => _acceptsExistingMarriages = v),
        ),
        const SizedBox(height: 8),
        Text(
          'Minimum Compatibility Score: ${_minScore.round()}%',
          style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w500),
        ),
        Slider(
          value: _minScore,
          min: 40,
          max: 95,
          divisions: 11,
          activeColor: NikahColors.primary,
          onChanged: (v) => setState(() => _minScore = v),
        ),
        const SizedBox(height: 16),
        FilledButton(
          onPressed: _saving ? null : _save,
          child: _saving
              ? const SizedBox(height: 18, width: 18, child: CircularProgressIndicator(strokeWidth: 2))
              : const Text('Save & Find Compatible Matches'),
        ),
      ],
    );
  }
}
