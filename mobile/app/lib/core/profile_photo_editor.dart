import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'photo_picker.dart';
import 'providers.dart';
import 'role_theme.dart';
import 'widgets.dart';

/// The signed-in user's avatar with a camera badge. Tap: take a photo, choose one from the gallery, or remove the
/// current one. The photo is uploaded to the server (never kept only on the phone) and the session is refreshed so
/// every screen shows it.
class ProfilePhotoEditor extends ConsumerStatefulWidget {
  const ProfilePhotoEditor({super.key, required this.name, this.url, this.radius = 36});

  final String name;
  final String? url;
  final double radius;

  @override
  ConsumerState<ProfilePhotoEditor> createState() => _ProfilePhotoEditorState();
}

class _ProfilePhotoEditorState extends ConsumerState<ProfilePhotoEditor> {
  bool _busy = false;

  Future<void> _choose() async {
    if (_busy) return;
    final action = await showModalBottomSheet<_Action>(
      context: context,
      showDragHandle: true,
      builder: (ctx) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              leading: const Icon(Icons.photo_camera_rounded),
              title: const Text('Take a photo'),
              onTap: () => Navigator.pop(ctx, _Action.camera),
            ),
            ListTile(
              leading: const Icon(Icons.photo_library_rounded),
              title: const Text('Choose from gallery'),
              onTap: () => Navigator.pop(ctx, _Action.gallery),
            ),
            if (widget.url != null)
              ListTile(
                leading: const Icon(Icons.delete_outline_rounded),
                title: const Text('Remove photo'),
                onTap: () => Navigator.pop(ctx, _Action.remove),
              ),
          ],
        ),
      ),
    );
    if (action == null || !mounted) return;

    setState(() => _busy = true);
    try {
      final auth = ref.read(authRepositoryProvider);
      if (action == _Action.remove) {
        await auth.removePhoto();
      } else {
        final picked = await ref.read(photoPickerProvider).pick(
            action == _Action.camera ? PhotoSource.camera : PhotoSource.gallery);
        if (picked == null) return; // cancelled
        await auth.uploadPhoto(picked.bytes, picked.name);
      }
      await ref.read(sessionProvider).reloadUser();
      if (mounted) {
        showSnack(context, action == _Action.remove ? 'Photo removed.' : 'Profile photo updated.');
      }
    } on PhotoPickException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } on ApiException catch (e) {
      if (mounted) {
        showSnack(context, e.fieldError('photo') ?? e.message, error: true);
      }
    } catch (_) {
      if (mounted) showSnack(context, 'Could not update the photo. Please try again.', error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final p = context.palette;
    final r = widget.radius;
    return Semantics(
      button: true,
      label: 'Change profile photo',
      excludeSemantics: true,
      child: GestureDetector(
        onTap: _choose,
        child: SizedBox(
          width: r * 2 + 8,
          height: r * 2 + 8,
          child: Stack(
            clipBehavior: Clip.none,
            alignment: Alignment.center,
            children: [
              PersonAvatar(name: widget.name, url: widget.url, radius: r),
              if (_busy)
                Container(
                  width: r * 2,
                  height: r * 2,
                  decoration: const BoxDecoration(shape: BoxShape.circle, color: Color(0x88000000)),
                  child: const Padding(
                    padding: EdgeInsets.all(18),
                    child: CircularProgressIndicator(strokeWidth: 3, color: Colors.white),
                  ),
                ),
              Positioned(
                right: 0,
                bottom: 0,
                child: Container(
                  padding: const EdgeInsets.all(6),
                  decoration: BoxDecoration(
                    gradient: p.signature,
                    shape: BoxShape.circle,
                    border: Border.all(color: Colors.white, width: 2),
                  ),
                  child: const Icon(Icons.photo_camera_rounded, size: 15, color: Colors.white),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

enum _Action { camera, gallery, remove }
