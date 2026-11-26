import 'package:flutter/material.dart';
import 'package:easy_localization/easy_localization.dart';
import '../core/widgets/custom_card.dart';

class PlaceholderScreen extends StatelessWidget {
  final String titleKey;

  const PlaceholderScreen({super.key, required this.titleKey});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Center(
        child: CustomCard(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(Icons.construction, size: 48, color: Theme.of(context).primaryColor),
              const SizedBox(height: 16),
              Text(
                titleKey.tr(),
                style: Theme.of(context).textTheme.headlineSmall,
              ),
              const SizedBox(height: 8),
              Text(
                'dashboard.coming_soon'.tr(),
                style: Theme.of(context).textTheme.bodyMedium,
              ),
            ],
          ),
        ),
      ),
    );
  }
}
