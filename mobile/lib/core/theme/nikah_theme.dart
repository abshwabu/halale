import 'package:flutter/material.dart';

/// Calm, low-saturation palette following WCAG AAA contrast and 4px spacing scale.
/// Avoids pure #000000 and #FFFFFF to prevent halation.
class NikahColors {
  static const background = Color(0xFFF7F6F2); // Warm off-white
  static const surface = Color(0xFFFCFBF8); // Soft elevated card
  static const surfaceMuted = Color(0xFFEFEDE6); // Subtle recessed tint
  static const border = Color(0xFFE2DFD5); // Hairline border

  static const primary = Color(0xFF2B5F52); // Muted deep sage/emerald (low saturation)
  static const primarySoft = Color(0xFFE6EFEA); // Soft sage tint
  static const onPrimary = Color(0xFFFAF9F6); // Warm off-white on primary

  static const textPrimary = Color(0xFF1A2220); // Deep charcoal (AAA on background)
  static const textSecondary = Color(0xFF525E5A); // Muted slate (AA+ / AAA)

  static const warningSoft = Color(0xFFF6EFE0);
  static const warningText = Color(0xFF6B4F12);
  static const danger = Color(0xFF9E3B33);
  static const dangerSoft = Color(0xFFF9EAEA);
}

class NikahTheme {
  static ThemeData light() {
    const colorScheme = ColorScheme.light(
      primary: NikahColors.primary,
      onPrimary: NikahColors.onPrimary,
      secondary: NikahColors.primary,
      surface: NikahColors.surface,
      onSurface: NikahColors.textPrimary,
      error: NikahColors.danger,
      onError: NikahColors.onPrimary,
      outline: NikahColors.border,
    );

    return ThemeData(
      useMaterial3: true,
      colorScheme: colorScheme,
      scaffoldBackgroundColor: NikahColors.background,
      appBarTheme: const AppBarTheme(
        backgroundColor: NikahColors.background,
        foregroundColor: NikahColors.textPrimary,
        elevation: 0,
        scrolledUnderElevation: 0,
        centerTitle: false,
        titleTextStyle: TextStyle(
          color: NikahColors.textPrimary,
          fontSize: 20,
          fontWeight: FontWeight.w600,
          letterSpacing: -0.2,
        ),
      ),
      cardTheme: CardThemeData(
        color: NikahColors.surface,
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(16),
          side: const BorderSide(color: NikahColors.border, width: 1),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: NikahColors.surface,
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: const BorderSide(color: NikahColors.border),
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: const BorderSide(color: NikahColors.border),
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: const BorderSide(color: NikahColors.primary, width: 1.5),
        ),
        labelStyle: const TextStyle(color: NikahColors.textSecondary),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          backgroundColor: NikahColors.primary,
          foregroundColor: NikahColors.onPrimary,
          minimumSize: const Size(0, 48),
          padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 12),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
          textStyle: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: NikahColors.textPrimary,
          minimumSize: const Size(0, 44),
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
          side: const BorderSide(color: NikahColors.border),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
          textStyle: const TextStyle(fontSize: 14, fontWeight: FontWeight.w500),
        ),
      ),
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: NikahColors.surface,
        indicatorColor: NikahColors.primarySoft,
        elevation: 0,
        height: 68,
        labelTextStyle: WidgetStateProperty.resolveWith((states) {
          final active = states.contains(WidgetState.selected);
          return TextStyle(
            fontSize: 12,
            fontWeight: active ? FontWeight.w600 : FontWeight.w500,
            color: active ? NikahColors.primary : NikahColors.textSecondary,
          );
        }),
      ),
      dividerTheme: const DividerThemeData(
        color: NikahColors.border,
        thickness: 1,
        space: 24,
      ),
    );
  }
}
