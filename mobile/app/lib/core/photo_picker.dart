import 'dart:typed_data';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';
import 'package:permission_handler/permission_handler.dart';

enum PhotoSource { camera, gallery }

class PickedPhoto {
  const PickedPhoto({required this.bytes, required this.name});

  final Uint8List bytes;
  final String name;
}

/// Why a photo could not be picked, in words the user can act on.
class PhotoPickException implements Exception {
  const PhotoPickException(this.message);

  final String message;
}

/// Chooses a profile photo from the camera or the gallery. Behind an interface so tests (and previews) need no
/// platform plugin.
abstract interface class PhotoPicker {
  Future<PickedPhoto?> pick(PhotoSource source);
}

class ImagePickerPhotoPicker implements PhotoPicker {
  final _picker = ImagePicker();

  @override
  Future<PickedPhoto?> pick(PhotoSource source) async {
    if (source == PhotoSource.camera) {
      // The manifest declares CAMERA (for video calls), so the system camera needs it granted first.
      final status = await Permission.camera.request();
      if (!status.isGranted) {
        throw const PhotoPickException(
            'Camera access is off. Allow it in your phone settings, or choose a photo from your gallery.');
      }
    }
    // Resized and compressed on the phone: a 12 MP photo becomes a few hundred KB (the server limit is 3 MB).
    final file = await _picker.pickImage(
      source: source == PhotoSource.camera ? ImageSource.camera : ImageSource.gallery,
      maxWidth: 1024,
      maxHeight: 1024,
      imageQuality: 85,
      preferredCameraDevice: CameraDevice.front,
    );
    if (file == null) return null; // cancelled
    final bytes = await file.readAsBytes();
    final name = file.name.isEmpty ? 'photo.jpg' : file.name;
    return PickedPhoto(bytes: bytes, name: name);
  }
}

final photoPickerProvider = Provider<PhotoPicker>((_) => ImagePickerPhotoPicker());
