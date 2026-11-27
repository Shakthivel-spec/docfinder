import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import 'providers.dart';
import 'role_theme.dart';
import 'theme.dart';
import 'widgets.dart';

/// One row of the side menu: a coloured icon tile, the name, an optional count and a chevron.
class DrawerEntry {
  const DrawerEntry({
    required this.icon,
    required this.label,
    required this.color,
    this.path,
    this.push = false,
    this.badge = 0,
    this.onTap,
    this.destructive = false,
  });

  final IconData icon;
  final String label;

  /// Tile colour (the icon and a soft tint of it).
  final Color color;

  /// Where it goes: `context.go(path)` for a tab, `context.push(path)` when [push].
  final String? path;
  final bool push;
  final int badge;

  /// Used instead of [path] (sign out).
  final VoidCallback? onTap;
  final bool destructive;
}

/// Lets any screen inside a tab shell open the shell's side menu.
class ShellDrawerScope extends InheritedWidget {
  const ShellDrawerScope({super.key, required this.scaffoldKey, required super.child});

  final GlobalKey<ScaffoldState> scaffoldKey;

  static GlobalKey<ScaffoldState>? maybeOf(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<ShellDrawerScope>()?.scaffoldKey;

  @override
  bool updateShouldNotify(ShellDrawerScope old) => scaffoldKey != old.scaffoldKey;
}

/// The hamburger button. Shown only inside a shell that has a side menu (so a pushed screen never gets a dead button).
class AppMenuButton extends StatelessWidget {
  const AppMenuButton({super.key});

  @override
  Widget build(BuildContext context) {
    final key = ShellDrawerScope.maybeOf(context);
    if (key == null) return const SizedBox.shrink();
    return IconButton(
      tooltip: 'Menu',
      icon: const Icon(Icons.menu_rounded),
      onPressed: () => key.currentState?.openDrawer(),
    );
  }
}

/// The side menu: who you are at the top, then every destination of the app with its own coloured icon.
class AppDrawer extends ConsumerWidget {
  const AppDrawer({super.key, required this.entries, required this.subtitle});

  final List<DrawerEntry> entries;

  /// Under the name, e.g. "Patient" or the doctor's speciality.
  final String subtitle;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(currentUserProvider).valueOrNull;
    final name = user?.doctor?.displayName ?? user?.name ?? '';
    final width = MediaQuery.sizeOf(context).width;

    return Drawer(
      width: width * 0.86 > 340 ? 340 : width * 0.86,
      backgroundColor: Colors.transparent,
      elevation: 0,
      child: DecoratedBox(
        decoration: BoxDecoration(
          gradient: LinearGradient(
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
            colors: [context.palette.brandTint, Colors.white, const Color(0xFFE9F6F3)],
          ),
          borderRadius: const BorderRadius.horizontal(right: Radius.circular(28)),
        ),
        child: SafeArea(
          child: Column(
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(18, 14, 8, 12),
                child: Row(
                  children: [
                    PersonAvatar(name: name, url: user?.photoUrl ?? user?.doctor?.photoUrl, radius: 28),
                    const SizedBox(width: 14),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: AppTheme.ink)),
                          const SizedBox(height: 2),
                          Text(subtitle, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 14, color: AppTheme.inkSoft)),
                        ],
                      ),
                    ),
                    IconButton(tooltip: 'Close menu', icon: const Icon(Icons.close_rounded, size: 26), onPressed: () => Navigator.of(context).pop()),
                  ],
                ),
              ),
              const Divider(height: 1),
              Expanded(
                child: ListView.separated(
                  padding: const EdgeInsets.fromLTRB(14, 12, 14, 16),
                  itemCount: entries.length,
                  separatorBuilder: (_, __) => const SizedBox(height: 4),
                  itemBuilder: (_, i) => _DrawerRow(entry: entries[i]),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _DrawerRow extends StatelessWidget {
  const _DrawerRow({required this.entry});

  final DrawerEntry entry;

  @override
  Widget build(BuildContext context) {
    final color = entry.destructive ? AppTheme.danger : entry.color;
    return Semantics(
      button: true,
      label: entry.label,
      excludeSemantics: true,
      child: InkWell(
        borderRadius: BorderRadius.circular(18),
        onTap: () {
          final router = GoRouter.of(context);
          Navigator.of(context).pop(); // close the menu first, then move
          if (entry.onTap != null) {
            entry.onTap!();
          } else if (entry.path != null) {
            entry.push ? router.push(entry.path!) : router.go(entry.path!);
          }
        },
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 8),
          child: Row(
            children: [
              Container(
                width: 46,
                height: 46,
                decoration: BoxDecoration(color: color.withValues(alpha: 0.14), borderRadius: BorderRadius.circular(14)),
                child: Icon(entry.icon, color: color, size: 25),
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Text(
                  entry.label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(fontSize: 17, fontWeight: FontWeight.w600, color: entry.destructive ? AppTheme.danger : AppTheme.ink),
                ),
              ),
              if (entry.badge > 0)
                Padding(
                  padding: const EdgeInsets.only(right: 8),
                  child: Text(entry.badge > 99 ? '99+' : '${entry.badge}', style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600, color: AppTheme.inkSoft)),
                ),
              const Icon(Icons.chevron_right_rounded, color: AppTheme.inkSoft, size: 24),
            ],
          ),
        ),
      ),
    );
  }
}
