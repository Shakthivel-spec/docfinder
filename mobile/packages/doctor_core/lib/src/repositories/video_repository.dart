import '../api/api_client.dart';
import '../models/json.dart';
import '../models/video.dart';

/// Video-room authorisation and session lifecycle. Credentials are issued only to the two participants,
/// inside the join window, and expire quickly. A 503 means the provider is not configured yet
/// (see `ApiException.isVideoNotConfigured`): never pretend a call is connected in that case.
class VideoRepository {
  /// [clientPlatform] ('android' | 'ios') is sent as `X-Client-Platform` so the server's consultation audit
  /// trail records which client joined. The server stores only those two values (anything else becomes "web").
  VideoRepository(this._api, {String? clientPlatform})
      : _headers = clientPlatform == null
            ? null
            : {'X-Client-Platform': clientPlatform};

  final ApiClient _api;
  final Map<String, String>? _headers;

  Future<JoinStatus> status(int appointmentId) async => JoinStatus.fromJson(
      (await _api.get('appointments/$appointmentId/join-status')).obj('data') ??
          const {});

  /// Checks the person in for the consultation (allowed while the room window is open; a repeat is a no-op).
  /// 403 `too_early` / `cannot_check_in` explain why not. Never changes the appointment status.
  Future<JoinStatus> checkIn(int appointmentId) async => JoinStatus.fromJson(
      (await _api.post('appointments/$appointmentId/check-in', headers: _headers)).obj('data') ?? const {});

  Future<VideoCredentials> token(int appointmentId) async =>
      VideoCredentials.fromJson(
          (await _api.post('appointments/$appointmentId/join-token',
                      headers: _headers))
                  .obj('data') ??
              const {});

  /// Call once the client has actually connected to the room.
  Future<VideoSessionInfo> start(int appointmentId) async =>
      VideoSessionInfo.fromJson(
          (await _api.post('appointments/$appointmentId/session-start',
                      headers: _headers))
                  .obj('data') ??
              const {});

  /// Call when leaving. With [hangup] (the End button) the call ends for BOTH participants and the other person's
  /// screen closes; without it this is a plain leave (a lost connection): the doctor leaving still ends the call,
  /// a patient who leaves can rejoin.
  Future<VideoSessionInfo> end(int appointmentId, {bool hangup = false}) async =>
      VideoSessionInfo.fromJson(
          (await _api.post('appointments/$appointmentId/session-end',
                      body: hangup ? {'hangup': true} : null,
                      headers: _headers))
                  .obj('data') ??
              const {});
}
