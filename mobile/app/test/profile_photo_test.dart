import 'dart:typed_data';

import 'package:doctor_app/core/photo_picker.dart';
import 'package:doctor_app/router.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';

class FakePicker implements PhotoPicker {
  PickedPhoto? result = PickedPhoto(bytes: Uint8List.fromList([1, 2, 3]), name: 'me.jpg');
  Object? error;
  final asked = <PhotoSource>[];

  @override
  Future<PickedPhoto?> pick(PhotoSource source) async {
    asked.add(source);
    if (error != null) throw error!;
    return result;
  }
}

void main() {
  late FakePicker picker;

  Future<TestApp> openProfile(WidgetTester tester, {required bool doctor, String? photo}) async {
    tester.view.physicalSize = const Size(800, 2400);
    tester.view.devicePixelRatio = 2;
    addTearDown(tester.view.reset);
    picker = FakePicker();
    final app = TestApp(token: 'stored', overrides: [photoPickerProvider.overrideWithValue(picker)]);
    app.auth.onMe = () async => AppUser.fromJson({
          ...userJson(role: doctor ? 'doctor' : 'patient'),
          if (photo != null) 'photo_url': photo,
        });
    await app.pump(tester);
    app.container.read(routerProvider).go(doctor ? '/doctor/profile' : '/patient/profile');
    await tester.pumpAndSettle();
    return app;
  }

  Finder camera() => find.byIcon(Icons.photo_camera_rounded);

  for (final doctor in [false, true]) {
    final who = doctor ? 'doctor' : 'patient';

    testWidgets('$who: choosing a gallery photo uploads it and refreshes the profile', (tester) async {
      final app = await openProfile(tester, doctor: doctor);
      expect(camera(), findsOneWidget);

      await tester.tap(camera());
      await tester.pumpAndSettle();
      expect(find.text('Take a photo'), findsOneWidget);
      expect(find.text('Remove photo'), findsNothing, reason: 'nothing to remove yet');
      await tester.tap(find.text('Choose from gallery'));
      await tester.pumpAndSettle();

      expect(picker.asked, [PhotoSource.gallery]);
      expect(app.auth.photoUploads, ['me.jpg']);
      expect(app.auth.meCalls, greaterThan(1), reason: 'the user is reloaded so every screen shows the photo');
      expect(find.text('Profile photo updated.'), findsOneWidget);
    });

    testWidgets('$who: taking a photo uses the camera', (tester) async {
      final app = await openProfile(tester, doctor: doctor);
      await tester.tap(camera());
      await tester.pumpAndSettle();
      await tester.tap(find.text('Take a photo'));
      await tester.pumpAndSettle();
      expect(picker.asked, [PhotoSource.camera]);
      expect(app.auth.photoUploads, hasLength(1));
    });

    testWidgets('$who: cancelling the picker changes nothing', (tester) async {
      final app = await openProfile(tester, doctor: doctor);
      picker.result = null;
      await tester.tap(camera());
      await tester.pumpAndSettle();
      await tester.tap(find.text('Choose from gallery'));
      await tester.pumpAndSettle();
      expect(app.auth.photoUploads, isEmpty);
      expect(find.text('Profile photo updated.'), findsNothing);
    });

    testWidgets('$who: an existing photo can be removed', (tester) async {
      final app = await openProfile(tester, doctor: doctor, photo: 'https://test.invalid/storage/x.jpg');
      await tester.tap(camera());
      await tester.pumpAndSettle();
      await tester.tap(find.text('Remove photo'));
      await tester.pumpAndSettle();
      expect(app.auth.photoRemovals, 1);
      expect(find.text('Photo removed.'), findsOneWidget);
    });

    testWidgets('$who: camera permission denied explains what to do', (tester) async {
      await openProfile(tester, doctor: doctor);
      picker.error = const PhotoPickException('Camera access is off. Allow it in your phone settings, or choose a photo from your gallery.');
      await tester.tap(camera());
      await tester.pumpAndSettle();
      await tester.tap(find.text('Take a photo'));
      await tester.pumpAndSettle();
      expect(find.textContaining('Camera access is off'), findsOneWidget);
    });

    testWidgets('$who: a server rejection (too big / wrong type) is shown, nothing is claimed saved', (tester) async {
      final app = await openProfile(tester, doctor: doctor);
      app.auth.photoError = const ApiException(
          statusCode: 422, message: 'invalid', fieldErrors: {'photo': ['The photo must be 3 MB or smaller.']});
      await tester.tap(camera());
      await tester.pumpAndSettle();
      await tester.tap(find.text('Choose from gallery'));
      await tester.pumpAndSettle();
      expect(find.text('The photo must be 3 MB or smaller.'), findsOneWidget);
      expect(find.text('Profile photo updated.'), findsNothing);
    });
  }
}
