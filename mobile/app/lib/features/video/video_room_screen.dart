import 'dart:async';

import 'package:agora_rtc_engine/agora_rtc_engine.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/foundation.dart' show kReleaseMode;
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:permission_handler/permission_handler.dart';
import 'package:wakelock_plus/wakelock_plus.dart';

import '../../core/providers.dart';
import '../../core/role_theme.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../notes/note_editor_sheet.dart';
import 'overrun_sheet.dart';

enum _Phase {
  checking,
  idle,
  blocked,
  joining,
  connected,
  reconnecting,
  error,
  ended
}

/// Consultation room (Agora RTC). The app never holds provider secrets: it asks the backend for a
/// short-lived, room-scoped token, which is issued only to the two participants inside the join window.
/// If the provider is not configured the server answers 503 and this screen says so. Nothing is simulated.
///
/// Flow: lobby (permission check, camera preview, who is already in the room) -> join -> live call
/// (a waiting room while alone) -> summary.
///
/// NOTE: written against agora_rtc_engine 6.x. It has not been run on a device in this repository because
/// that needs Agora credentials on the server and a physical/emulated device.
class VideoRoomScreen extends ConsumerStatefulWidget {
  const VideoRoomScreen({
    super.key,
    required this.appointmentId,
    this.otherName,
    @visibleForTesting this.debugShowLiveLayout = false,
  });

  /// Tests only: lay the screen out as a connected call, with no Agora engine, so the controls and the Take Notes
  /// button can be checked without a real call.
  final bool debugShowLiveLayout;

  final int appointmentId;

  /// The other participant's name, for the waiting room. Optional: a generic label is used without it.
  final String? otherName;

  @override
  ConsumerState<VideoRoomScreen> createState() => _VideoRoomScreenState();
}

class _VideoRoomScreenState extends ConsumerState<VideoRoomScreen>
    with WidgetsBindingObserver {
  _Phase _phase = _Phase.checking;
  String? _message;
  JoinStatus? _status;
  VideoCredentials? _creds;

  RtcEngine? _engine;
  bool _previewing = false;
  bool _previewBusy = false;
  bool _permanentlyDenied = false;

  int? _remoteUid;
  bool _remoteVideoOn = false;
  bool _remoteAudioOn = false;

  bool _micOn = true;
  bool _camOn = true;
  bool _audioOnly = false;
  bool _speakerOn = true;
  bool _videoPausedForBackground = false;

  /// 0 unknown, 1 lost, 2 poor, 3 fair, 4 good.
  int _quality = 0;

  Timer? _clock;
  Timer? _statusPoll;

  /// Polls the session while connected so the call closes when the OTHER side hangs up (the SDK only tells us the
  /// remote left the channel, not that the consultation ended).
  Timer? _livePoll;
  int _liveTicks = 0;
  String? _endedBy;
  OverrunSnapshot? _overrun;
  Duration _elapsed = Duration.zero;
  Duration? _finalDuration;
  bool _leaving = false;

  /// True once the doctor saved final notes in this visit to the room (the button then says so).
  bool _notesSaved = false;

  VideoRepository get _video => ref.read(videoRepositoryProvider);
  bool get _isDoctor =>
      ref.read(currentUserProvider).valueOrNull?.isDoctor ?? false;
  String get _other =>
      widget.otherName ?? (_isDoctor ? 'the patient' : 'your doctor');
  bool get _live => _phase == _Phase.connected || _phase == _Phase.reconnecting;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    if (widget.debugShowLiveLayout) {
      _phase = _Phase.connected;
      // The same server watch a real connected call runs (no Agora involved), so the remote-hang-up and overdue
      // behaviour can be tested.
      _livePoll = Timer.periodic(
          const Duration(seconds: 3), (_) => unawaited(_pollLive()));
      return;
    }
    unawaited(_checkStatus());
    // Eligibility and the other person's presence change while the lobby is open.
    _statusPoll = Timer.periodic(const Duration(seconds: 5), (_) {
      if (_phase == _Phase.idle || _phase == _Phase.error) {
        unawaited(_checkStatus());
      }
    });
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _clock?.cancel();
    _statusPoll?.cancel();
    _livePoll?.cancel();
    unawaited(_teardown());
    super.dispose();
  }

  // ---- app lifecycle ------------------------------------------------------------------------------

  /// Backgrounded mid-call: stop sending video and release the camera (Android needs that, iOS suspends it
  /// anyway), keep the connection. Audio may still be cut by the OS after a while: there is no foreground
  /// service in this build, so the lobby tells people to stay in the app.
  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    final engine = _engine;
    if (engine == null || !_live) return;

    switch (state) {
      case AppLifecycleState.paused:
      case AppLifecycleState.hidden:
        if (!_audioOnly && !_videoPausedForBackground) {
          _videoPausedForBackground = true;
          unawaited(engine.muteLocalVideoStream(true));
          unawaited(engine.enableLocalVideo(false));
        }
      case AppLifecycleState.resumed:
        if (_videoPausedForBackground) {
          _videoPausedForBackground = false;
          if (!_audioOnly) {
            unawaited(engine.enableLocalVideo(true));
            unawaited(engine.muteLocalVideoStream(!_camOn));
          }
        }
        // The call may have ended or timed out while we were away.
        unawaited(_checkStatus(quiet: true));
      case AppLifecycleState.inactive:
      case AppLifecycleState.detached:
        break;
    }
  }

  // ---- status -----------------------------------------------------------------------------------

  Future<void> _checkStatus({bool quiet = false}) async {
    try {
      final status = await _video.status(widget.appointmentId);
      if (!mounted) return;
      setState(() {
        _status = status;
        if (quiet ||
            _live ||
            _phase == _Phase.joining ||
            _phase == _Phase.ended) {
          return;
        }
        _message = null;
        _phase = status.videoConfigured ? _Phase.idle : _Phase.blocked;
        if (!status.videoConfigured) {
          _message =
              'Video consultations are pending configuration by the administrator.';
        }
      });
    } on ApiException catch (e) {
      if (!mounted || quiet || _live) return;
      setState(() {
        _phase = _Phase.error;
        _message = e.message;
      });
    }
  }

  // ---- permissions + preview -----------------------------------------------------------------------

  /// Asks for the microphone (required) and camera (optional: audio-only is still a consultation).
  Future<bool> _ensurePermissions() async {
    final statuses = await [Permission.microphone, Permission.camera].request();
    final mic = statuses[Permission.microphone]?.isGranted ?? false;
    final cam = statuses[Permission.camera]?.isGranted ?? false;
    _permanentlyDenied =
        (statuses[Permission.microphone]?.isPermanentlyDenied ?? false) ||
            (statuses[Permission.camera]?.isPermanentlyDenied ?? false);
    if (!mic) return false;
    _audioOnly = !cam;
    _camOn = cam;
    return true;
  }

  Future<void> _ensureEngine(VideoCredentials creds) async {
    if (_engine != null) return;
    final engine = createAgoraRtcEngine();
    _engine = engine;
    await engine.initialize(
      RtcEngineContext(
          appId: creds.appId,
          channelProfile: ChannelProfileType.channelProfileCommunication),
    );
    engine.registerEventHandler(_handler());
  }

  /// Credentials are short-lived; reuse the ones fetched for the preview only while they have time left.
  Future<VideoCredentials> _freshCreds() async {
    final c = _creds;
    if (c != null &&
        c.expiresAt
            .isAfter(DateTime.now().toUtc().add(const Duration(minutes: 2)))) {
      return c;
    }
    final fresh = await _video.token(widget.appointmentId);
    _creds = fresh;
    return fresh;
  }

  Future<void> _startPreview() async {
    if (_previewBusy || _previewing) return;
    setState(() {
      _previewBusy = true;
      _message = null;
    });
    try {
      if (!await _ensurePermissions()) {
        if (!mounted) return;
        setState(() {
          _previewBusy = false;
          _phase = _Phase.error;
          _message =
              'Microphone access is required. Allow it in your device settings and try again.';
        });
        return;
      }
      final creds = await _freshCreds();
      await _ensureEngine(creds);
      final engine = _engine!;
      if (!_audioOnly) {
        await engine.enableVideo();
        await engine.startPreview();
      }
      await engine.enableAudio();
      if (!mounted) return;
      setState(() {
        _previewing = true;
        _previewBusy = false;
      });
    } on ApiException catch (e) {
      await _teardown();
      if (!mounted) return;
      setState(() {
        _previewBusy = false;
        _phase = e.isVideoNotConfigured ? _Phase.blocked : _Phase.error;
        _message = e.message;
      });
    } catch (e) {
      debugPrint('[video-room] preview failed: $e');
      await _teardown();
      if (!mounted) return;
      setState(() {
        _previewBusy = false;
        _phase = _Phase.error;
        _message =
            'Could not start the camera. Please try again.${_technical(e)}';
      });
    }
  }

  // ---- joining -----------------------------------------------------------------------------------

  RtcEngineEventHandler _handler() => RtcEngineEventHandler(
        onJoinChannelSuccess: (connection, elapsed) =>
            unawaited(_onConnected()),
        onUserJoined: (connection, remoteUid, elapsed) {
          if (mounted) setState(() => _remoteUid = remoteUid);
        },
        onUserOffline: (connection, remoteUid, reason) {
          if (!mounted) return;
          setState(() {
            _remoteUid = null;
            _remoteVideoOn = false;
            _remoteAudioOn = false;
          });
          // They left the channel: ask the server whether they ended the call or just dropped (then we keep waiting).
          unawaited(_pollLive());
        },
        onRemoteVideoStateChanged:
            (connection, remoteUid, state, reason, elapsed) {
          if (!mounted) return;
          setState(() {
            _remoteVideoOn =
                state == RemoteVideoState.remoteVideoStateDecoding ||
                    state == RemoteVideoState.remoteVideoStateStarting;
          });
        },
        onRemoteAudioStateChanged:
            (connection, remoteUid, state, reason, elapsed) {
          if (!mounted) return;
          setState(() {
            _remoteAudioOn =
                state == RemoteAudioState.remoteAudioStateDecoding ||
                    state == RemoteAudioState.remoteAudioStateStarting;
          });
        },
        // remoteUid 0 is our own link quality.
        onNetworkQuality: (connection, remoteUid, txQuality, rxQuality) {
          if (!mounted || remoteUid != 0) return;
          final worst = [_level(txQuality), _level(rxQuality)]
              .reduce((a, b) => a < b ? a : b);
          if (worst != _quality) setState(() => _quality = worst);
        },
        onConnectionStateChanged: (connection, state, reason) {
          if (!mounted || _leaving) return;
          if (state == ConnectionStateType.connectionStateReconnecting) {
            setState(() => _phase = _Phase.reconnecting);
          }
          if (state == ConnectionStateType.connectionStateConnected &&
              _phase == _Phase.reconnecting) {
            setState(() => _phase = _Phase.connected);
          }
          if (state == ConnectionStateType.connectionStateFailed) {
            setState(() {
              _phase = _Phase.error;
              _message =
                  'The connection failed. Check your network and rejoin.';
            });
            unawaited(_teardown());
          }
        },
        // Tokens are short-lived: fetch a fresh one (re-authorised by the server) before this one lapses.
        onTokenPrivilegeWillExpire: (connection, token) =>
            unawaited(_renewToken()),
        onError: (code, msg) => debugPrint('Agora error $code $msg'),
      );

  /// 1 lost, 2 poor, 3 fair, 4 good, 0 unknown.
  int _level(QualityType q) => switch (q) {
        QualityType.qualityExcellent => 4,
        QualityType.qualityGood => 3,
        QualityType.qualityPoor => 2,
        QualityType.qualityBad ||
        QualityType.qualityVbad ||
        QualityType.qualityDown =>
          1,
        _ => 0,
      };

  Future<void> _join() async {
    setState(() {
      _phase = _Phase.joining;
      _message = null;
    });

    try {
      if (!_previewing && !await _ensurePermissions()) {
        if (!mounted) return;
        setState(() {
          _phase = _Phase.error;
          _message =
              'Microphone access is required. Allow it in your device settings and try again.';
        });
        return;
      }

      _stage = 'credentials';
      final creds = await _freshCreds();
      _stage = 'engine';
      await _ensureEngine(creds);
      final engine = _engine!;

      if (!_previewing) {
        _stage = 'camera and audio';
        if (!_audioOnly) {
          await engine.enableVideo();
          await engine.startPreview();
        }
        await engine.enableAudio();
      }
      // The loudspeaker is switched on after joining (see _onConnected): Agora answers "not ready" (-3) when
      // the audio route is set before the channel exists, which is what used to make every join fail.

      _stage = 'joinChannel';
      await engine.joinChannel(
        token: creds.token,
        channelId: creds.channel,
        uid: creds.uid,
        options: ChannelMediaOptions(
          clientRoleType: ClientRoleType.clientRoleBroadcaster,
          channelProfile: ChannelProfileType.channelProfileCommunication,
          publishCameraTrack: !_audioOnly,
          publishMicrophoneTrack: true,
          autoSubscribeAudio: true,
          autoSubscribeVideo: true,
        ),
      );
    } on ApiException catch (e) {
      await _teardown();
      if (!mounted) return;
      setState(() {
        // 503 = provider not configured on the server.
        _phase = e.isVideoNotConfigured ? _Phase.blocked : _Phase.error;
        _message = e.message;
      });
    } catch (e) {
      debugPrint('[video-room] join failed: $e');
      await _teardown();
      if (!mounted) return;
      setState(() {
        _phase = _Phase.error;
        _message =
            'Could not join the consultation. Please try again.${_technical(e)}';
      });
    }
  }

  /// The real reason (an Agora error code, a missing library...) appended to the friendly message in test builds
  /// only, so a failed join can be diagnosed from a screenshot. Release builds keep the plain message.
  String _stage = '';

  String _technical(Object e) {
    if (kReleaseMode) return '';
    final text = e is AgoraRtcException
        ? 'Agora ${e.code}: ${e.message}'
        : '${e.runtimeType}: $e';
    final shown = text.length > 220 ? text.substring(0, 220) : text;
    return '\n\n[$shown${_stage.isEmpty ? '' : ' at $_stage'}]';
  }

  Future<void> _onConnected() async {
    final engine = _engine;
    try {
      // Tell the server we are really in the room (starts the session / marks the appointment In Progress).
      await _video.start(widget.appointmentId);
    } catch (e) {
      debugPrint('session-start failed: $e');
    }
    if (engine != null) {
      // Video calls default to the loudspeaker. Not essential: a failure here must not end the call.
      try {
        await engine.setEnableSpeakerphone(true);
      } catch (e) {
        debugPrint('speakerphone failed: $e');
      }
      // The lobby toggles (join muted / camera off) apply now that we are published.
      try {
        if (!_micOn) await engine.muteLocalAudioStream(true);
        if (!_camOn && !_audioOnly) await engine.muteLocalVideoStream(true);
      } catch (e) {
        debugPrint('initial mute state failed: $e');
      }
    }
    if (!mounted) return;
    setState(() {
      _phase = _Phase.connected;
      _previewing = false;
    });
    unawaited(WakelockPlus.enable());
    unawaited(
        SystemChrome.setEnabledSystemUIMode(SystemUiMode.immersiveSticky));
    _clock?.cancel();
    _elapsed = Duration.zero;
    _clock = Timer.periodic(const Duration(seconds: 1), (_) {
      if (mounted) setState(() => _elapsed += const Duration(seconds: 1));
    });
    _livePoll?.cancel();
    _liveTicks = 0;
    _livePoll =
        Timer.periodic(const Duration(seconds: 3), (_) => unawaited(_pollLive()));
  }

  /// One server check while connected: has the other side ended the call? Also refreshes the time-left banner and,
  /// for the doctor, the overdue panel.
  Future<void> _pollLive() async {
    if (!mounted || _leaving || !_live) return;
    try {
      final status = await _video.status(widget.appointmentId);
      if (!mounted || _leaving) return;
      setState(() => _status = status);
      if (status.callEnded) {
        await _remoteEnded(status.endedBy);
        return;
      }
      _liveTicks++;
      if (_isDoctor && status.overdue && _liveTicks % 5 == 0) {
        unawaited(_refreshOverrun());
      }
    } catch (_) {
      // A dropped request must never close a call: the next tick tries again.
    }
  }

  Future<void> _refreshOverrun() async {
    try {
      final snap =
          await ref.read(overrunRepositoryProvider).snapshot(widget.appointmentId);
      if (mounted) setState(() => _overrun = snap);
    } catch (_) {}
  }

  /// The other participant ended the call: release the camera, microphone and SDK, then show the summary. Runs once.
  Future<void> _remoteEnded(String? by) async {
    if (_leaving) return;
    _leaving = true;
    _clock?.cancel();
    _livePoll?.cancel();
    final spent = _elapsed;
    await _teardown();
    if (!mounted) return;
    setState(() {
      _phase = _Phase.ended;
      _finalDuration = spent;
      _endedBy = by;
      _remoteUid = null;
    });
  }

  // ---- time left / overdue ------------------------------------------------------------------------

  /// Time left until the booked end. Turns amber once the time is up; the doctor can tap it for the overdue panel
  /// (continue, complete, or move the next patient). Nothing here ever ends the call by itself.
  Widget _timeBanner() {
    final ends = _status?.endsAt;
    // Always a Positioned: a plain zero-size child would make the surrounding Stack shrink to nothing.
    if (ends == null) {
      return const Positioned(top: 0, left: 0, child: SizedBox.shrink());
    }
    final left = ends.difference(DateTime.now());
    final over = left.isNegative;
    final waitingNext = _overrun?.next?.waiting ?? false;
    final text = over
        ? 'Time is up · ${Fmt.duration(left.abs())} over'
        : '${Fmt.duration(left)} left';
    return Positioned(
      top: 12,
      left: 0,
      right: 0,
      child: Center(
        child: Semantics(
          liveRegion: over,
          button: _isDoctor && over,
          child: GestureDetector(
            onTap: _isDoctor && over ? _openOverrun : null,
            child: Container(
              margin: const EdgeInsets.fromLTRB(16, 56, 16, 0),
              padding: const EdgeInsets.symmetric(vertical: 6, horizontal: 12),
              decoration: BoxDecoration(
                color: over
                    ? const Color(0xFFFBBF24)
                    : AppTheme.callBackground.withValues(alpha: 0.7),
                borderRadius: BorderRadius.circular(99),
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(over ? Icons.timer_off_rounded : Icons.timer_outlined,
                      size: 15,
                      color: over ? const Color(0xFF020617) : Colors.white70),
                  const SizedBox(width: 6),
                  Flexible(
                    child: Text(
                      waitingNext && over ? '$text · next waiting' : text,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(
                          fontSize: 12,
                          fontWeight: FontWeight.w600,
                          color: over ? const Color(0xFF020617) : Colors.white),
                    ),
                  ),
                  if (_isDoctor && over) ...[
                    const SizedBox(width: 6),
                    const Icon(Icons.chevron_right_rounded,
                        size: 16, color: Color(0xFF020617)),
                  ],
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _openOverrun() async {
    final action = await showOverrunSheet(context, appointmentId: widget.appointmentId);
    if (!mounted) return;
    if (action == OverrunAction.complete) await _leave();
    unawaited(_refreshOverrun());
  }

  Future<void> _renewToken() async {
    try {
      final fresh = await _video.token(widget.appointmentId);
      _creds = fresh;
      await _engine?.renewToken(fresh.token);
    } catch (_) {
      if (mounted) {
        showSnack(
            context, 'Could not refresh your session. The call may end soon.',
            error: true);
      }
    }
  }

  // ---- consultation notes ------------------------------------------------------------------------

  /// The notes editor is a bottom sheet over this screen: the call (audio, video, timer) keeps running underneath.
  Future<void> _openNotes() async {
    final saved =
        await showNoteEditor(context, appointmentId: widget.appointmentId);
    if (saved == null || !mounted) return;
    setState(() => _notesSaved = true);
    showSnack(context, 'Consultation notes saved.');
  }

  // ---- controls ------------------------------------------------------------------------------------

  Future<void> _toggleMic() async {
    setState(() => _micOn = !_micOn);
    await _engine?.muteLocalAudioStream(!_micOn);
  }

  Future<void> _toggleCam() async {
    if (_audioOnly) return;
    setState(() => _camOn = !_camOn);
    await _engine?.muteLocalVideoStream(!_camOn);
  }

  Future<void> _switchCamera() async {
    if (_audioOnly || !_camOn) return;
    await _engine?.switchCamera();
  }

  Future<void> _toggleSpeaker() async {
    setState(() => _speakerOn = !_speakerOn);
    await _engine?.setEnableSpeakerphone(_speakerOn);
  }

  Future<void> _confirmLeave() async {
    final ok = await confirmDialog(
      context,
      title: _isDoctor ? 'End this consultation?' : 'Leave the call?',
      message: _isDoctor
          ? 'This ends the call for you and the patient. You can rejoin while the join window is open.'
          : 'This ends the call for you and your doctor. You can rejoin while the join window is open.',
      confirmLabel: _isDoctor ? 'End consultation' : 'End call',
    );
    if (ok != null) await _leave();
  }

  Future<void> _leave() async {
    if (_leaving) return;
    _leaving = true;
    _clock?.cancel();
    _livePoll?.cancel();
    final spent = _elapsed;
    await _teardown();
    try {
      // hangup: the End button ends the consultation for BOTH sides, so the other person's screen closes.
      await _video.end(widget.appointmentId, hangup: true);
    } catch (_) {
      // Leaving must always work from the user's point of view.
    }
    if (!mounted) return;
    setState(() {
      _phase = _Phase.ended;
      _finalDuration = spent;
      _remoteUid = null;
    });
  }

  Future<void> _teardown() async {
    unawaited(WakelockPlus.disable());
    unawaited(SystemChrome.setEnabledSystemUIMode(SystemUiMode.edgeToEdge));
    final engine = _engine;
    _engine = null;
    _previewing = false;
    if (engine == null) return;
    try {
      await engine.leaveChannel();
      await engine.release();
    } catch (_) {
      // Already disconnected.
    }
  }

  // ---- UI ---------------------------------------------------------------------------------------

  @override
  Widget build(BuildContext context) {
    // Subscribed, so role-dependent parts (Take Notes is the doctor's) appear as soon as the user is known.
    ref.watch(currentUserProvider);
    return PopScope(
      canPop: !_live,
      onPopInvokedWithResult: (didPop, _) async {
        if (!didPop && _live) await _confirmLeave();
      },
      child: Scaffold(
        backgroundColor: AppTheme.callBackground,
        appBar: AppBar(
          backgroundColor: AppTheme.callBackground,
          foregroundColor: Colors.white,
          leading: const AppBackButton(),
          title: Text(
            _live
                ? (_phase == _Phase.reconnecting
                    ? 'Reconnecting…'
                    : Fmt.duration(_elapsed))
                : 'Consultation',
            style:
                const TextStyle(fontFeatures: [FontFeature.tabularFigures()]),
          ),
          actions: [
            if (_live) _QualityBadge(level: _quality),
            const SizedBox(width: 8)
          ],
        ),
        body: SafeArea(
          child: switch (_phase) {
            _Phase.ended => _summary(),
            _Phase.connected || _Phase.reconnecting => _liveCall(),
            _ => _lobby(),
          },
        ),
      ),
    );
  }

  Widget _lobby() {
    final status = _status;
    final canJoin = _phase == _Phase.idle && (status?.canJoin ?? false);
    final present = status?.otherPartyPresent ?? false;
    final busy = _phase == _Phase.checking || _phase == _Phase.joining;

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        if (_phase != _Phase.blocked) _previewCard(canJoin),
        const SizedBox(height: 16),
        Container(
          padding: const EdgeInsets.all(20),
          decoration: BoxDecoration(
              color: Colors.white, borderRadius: BorderRadius.circular(10)),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (_phase == _Phase.blocked) ...[
                const Center(
                  child: CircleAvatar(
                    radius: 28,
                    backgroundColor: AppTheme.surfaceLavender,
                    child: Icon(Icons.videocam_rounded,
                        color: AppTheme.warning, size: 28),
                  ),
                ),
                const SizedBox(height: 12),
                const Center(
                  child: Text('Video is not set up yet',
                      style:
                          TextStyle(fontWeight: FontWeight.w600, fontSize: 15)),
                ),
                const SizedBox(height: 8),
                Text(
                  _message ??
                      'Video consultations are pending configuration by the administrator.',
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: AppTheme.inkSoft),
                ),
                const SizedBox(height: 8),
                const Text(
                  'Your appointment is still booked.',
                  textAlign: TextAlign.center,
                  style: TextStyle(color: AppTheme.inkMuted, fontSize: 12),
                ),
              ] else ...[
                Text(
                  _phase == _Phase.joining ? 'Joining…' : 'Ready to join?',
                  style: const TextStyle(
                      fontWeight: FontWeight.w600, fontSize: 17),
                ),
                const SizedBox(height: 14),
                // Waiting room: who is here already
                Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                      color: AppTheme.background,
                      borderRadius: BorderRadius.circular(8)),
                  child: Row(
                    children: [
                      PersonAvatar(name: widget.otherName ?? '?', radius: 20),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              widget.otherName ??
                                  (_isDoctor ? 'Patient' : 'Doctor'),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style:
                                  const TextStyle(fontWeight: FontWeight.w700),
                            ),
                            Row(
                              children: [
                                Container(
                                  width: 8,
                                  height: 8,
                                  decoration: BoxDecoration(
                                    shape: BoxShape.circle,
                                    color: present
                                        ? AppTheme.success
                                        : AppTheme.border,
                                  ),
                                ),
                                const SizedBox(width: 6),
                                Text(
                                  present
                                      ? 'In the room'
                                      : 'Not in the room yet',
                                  style: TextStyle(
                                    fontSize: 12,
                                    color: present
                                        ? AppTheme.success
                                        : AppTheme.inkMuted,
                                  ),
                                ),
                              ],
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 14),
                const Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Icon(Icons.lock_outline_rounded,
                        size: 16, color: AppTheme.inkMuted),
                    SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        'This call is private and is not recorded. Camera and microphone are used only during this consultation. Keep the app open during the call.',
                        style: TextStyle(color: AppTheme.inkSoft, fontSize: 12),
                      ),
                    ),
                  ],
                ),
                if (_phase == _Phase.error && _message != null) ...[
                  const SizedBox(height: 12),
                  NoticeBanner(
                      message: _message!,
                      error: true,
                      icon: Icons.error_outline_rounded),
                  if (_permanentlyDenied)
                    const Align(
                      alignment: Alignment.centerLeft,
                      child: TextButton(
                          onPressed: openAppSettings,
                          child: Text('Open settings')),
                    ),
                ],
                if (status != null &&
                    !status.canJoin &&
                    status.reason != null &&
                    _phase == _Phase.idle) ...[
                  const SizedBox(height: 12),
                  NoticeBanner(
                      message: status.reason!, icon: Icons.schedule_rounded),
                ],
                const SizedBox(height: 16),
                BusyButton(
                  label: _phase == _Phase.error
                      ? 'Try again'
                      : (present ? 'Join now' : 'Join and wait'),
                  busy: busy,
                  onPressed: (canJoin || _phase == _Phase.error)
                      ? (_phase == _Phase.error ? _checkThenJoin : _join)
                      : null,
                ),
              ],
              // Doctors can write notes before the call starts or while the video cannot connect (waiting for the
              // patient, provider not set up): the notes belong to the consultation, not to a live connection.
              if (_isDoctor) ...[
                const SizedBox(height: 10),
                BusyButton(
                  label: _notesSaved ? 'Edit consultation notes' : 'Take notes',
                  icon: Icons.edit_note_rounded,
                  secondary: true,
                  onPressed: _openNotes,
                ),
              ],
              const SizedBox(height: 4),
              Center(
                child: TextButton(
                  onPressed: () => context.pop(),
                  child: const Text('Return to appointment'),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _previewCard(bool canJoin) {
    final engine = _engine;
    return AspectRatio(
      aspectRatio: 4 / 3,
      child: ClipRRect(
        borderRadius: BorderRadius.circular(10),
        child: Container(
          color: AppTheme.callSurface,
          child: Stack(
            fit: StackFit.expand,
            children: [
              if (_previewing && engine != null && _camOn && !_audioOnly)
                AgoraVideoView(
                  controller: VideoViewController(
                      rtcEngine: engine, canvas: const VideoCanvas(uid: 0)),
                )
              else
                Center(
                  // Scrolls instead of overflowing if the text is large (Poppins is taller than most fonts).
                  child: SingleChildScrollView(
                    padding: const EdgeInsets.all(20),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Icon(
                          _previewing
                              ? Icons.videocam_off_rounded
                              : Icons.videocam_rounded,
                          color: Colors.white54,
                          size: 40,
                        ),
                        const SizedBox(height: 12),
                        Text(
                          _previewing
                              ? (_audioOnly
                                  ? 'Camera blocked: you will join with audio only'
                                  : 'Your camera is off')
                              : 'Check your camera and microphone before you join. Nothing is shared until you press Join.',
                          textAlign: TextAlign.center,
                          style: const TextStyle(color: Colors.white70),
                        ),
                        if (!_previewing) ...[
                          const SizedBox(height: 14),
                          FilledButton(
                            style: FilledButton.styleFrom(
                                backgroundColor: Colors.white,
                                foregroundColor: AppTheme.ink),
                            onPressed:
                                canJoin && !_previewBusy ? _startPreview : null,
                            child: Text(_previewBusy
                                ? 'Starting…'
                                : 'Check camera & microphone'),
                          ),
                          if (!canJoin &&
                              _status != null &&
                              _status!.reason != null) ...[
                            const SizedBox(height: 8),
                            Text(
                              _status!.reason!,
                              textAlign: TextAlign.center,
                              style: const TextStyle(
                                  color: Colors.white54, fontSize: 12),
                            ),
                          ],
                        ],
                      ],
                    ),
                  ),
                ),
              if (_previewing)
                Positioned(
                  left: 0,
                  right: 0,
                  bottom: 12,
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      _RoundButton(
                        icon:
                            _micOn ? Icons.mic_rounded : Icons.mic_off_rounded,
                        off: !_micOn,
                        label: _micOn ? 'Mute microphone' : 'Unmute microphone',
                        size: 48,
                        onTap: () => setState(() => _micOn = !_micOn),
                      ),
                      const SizedBox(width: 14),
                      _RoundButton(
                        icon: _camOn
                            ? Icons.videocam_rounded
                            : Icons.videocam_off_rounded,
                        off: !_camOn,
                        label: _camOn ? 'Turn camera off' : 'Turn camera on',
                        size: 48,
                        onTap: _audioOnly
                            ? null
                            : () => setState(() => _camOn = !_camOn),
                      ),
                    ],
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _checkThenJoin() async {
    await _checkStatus();
    if (_phase == _Phase.idle && (_status?.canJoin ?? false)) await _join();
  }

  Widget _liveCall() {
    final engine = _engine;
    final creds = _creds;
    final waiting = _remoteUid == null;
    final showLocal = engine != null && _camOn && !_audioOnly;

    final localView = (engine != null)
        ? AgoraVideoView(
            controller: VideoViewController(
                rtcEngine: engine, canvas: const VideoCanvas(uid: 0)))
        : const SizedBox.shrink();

    return Stack(
      children: [
        // Remote video, or yours full-screen while you are waiting
        Positioned.fill(
          child: !waiting && engine != null && creds != null && _remoteVideoOn
              ? AgoraVideoView(
                  controller: VideoViewController.remote(
                    rtcEngine: engine,
                    canvas: VideoCanvas(uid: _remoteUid),
                    connection: RtcConnection(channelId: creds.channel),
                  ),
                )
              : (waiting && showLocal)
                  ? localView
                  : Center(
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          PersonAvatar(
                              name: widget.otherName ?? '?', radius: 44),
                          const SizedBox(height: 14),
                          Text(
                            waiting ? '' : '$_other\'s camera is off',
                            style: const TextStyle(color: Colors.white70),
                          ),
                        ],
                      ),
                    ),
        ),

        // Waiting room
        if (waiting)
          Positioned(
            left: 16,
            right: 16,
            top: 12,
            child: Container(
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(
                color: AppTheme.callBackground.withValues(alpha: 0.75),
                borderRadius: BorderRadius.circular(10),
              ),
              child: Row(
                children: [
                  PersonAvatar(name: widget.otherName ?? '?', radius: 20),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('Waiting for $_other',
                            style: const TextStyle(
                                color: Colors.white,
                                fontWeight: FontWeight.w700)),
                        const Text(
                          'You will see each other as soon as they join.',
                          style: TextStyle(color: Colors.white70, fontSize: 12),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),

        // Time left, or the overdue notice
        _timeBanner(),

        // Remote muted
        if (!waiting && !_remoteAudioOn)
          Positioned(
            left: 12,
            top: 12,
            child: _Chip(icon: Icons.mic_off_rounded, text: '$_other is muted'),
          ),

        // Reconnecting
        if (_phase == _Phase.reconnecting)
          Positioned(
            left: 16,
            right: 16,
            top: 12,
            child: Semantics(
              liveRegion: true,
              child: Container(
                padding:
                    const EdgeInsets.symmetric(vertical: 10, horizontal: 14),
                decoration: BoxDecoration(
                    color: const Color(0xFFFBBF24),
                    borderRadius: BorderRadius.circular(99)),
                child: const Text(
                  'Connection lost. Reconnecting…',
                  textAlign: TextAlign.center,
                  style: TextStyle(
                      color: Color(0xFF020617), fontWeight: FontWeight.w700),
                ),
              ),
            ),
          ),

        // Picture-in-picture: you, once the other person is in
        if (!waiting && showLocal)
          Positioned(
            right: 12,
            top: 12,
            width: 110,
            height: 150,
            child: ClipRRect(
                borderRadius: BorderRadius.circular(8), child: localView),
          ),

        if (_audioOnly)
          const Positioned(
            left: 12,
            right: 12,
            bottom: 150,
            child: Text(
              'Camera is off (permission not granted): you are joined with audio only.',
              textAlign: TextAlign.center,
              style: TextStyle(color: Colors.amber, fontSize: 12),
            ),
          ),

        // Take Notes: above the call controls (never between the buttons), doctors only.
        if (_isDoctor)
          Positioned(
            right: 16,
            bottom: 90,
            child: FadeSlideIn(
              child: _TakeNotesButton(saved: _notesSaved, onTap: _openNotes),
            ),
          ),

        // Controls
        Positioned(
          left: 0,
          right: 0,
          bottom: 20,
          // Scales down (never overflows) on a 320 dp phone, where five 56 dp buttons and their gaps are 8 px too wide.
          child: FittedBox(
            fit: BoxFit.scaleDown,
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                _RoundButton(
                  icon: _micOn ? Icons.mic_rounded : Icons.mic_off_rounded,
                  off: !_micOn,
                  label: _micOn ? 'Mute microphone' : 'Unmute microphone',
                  onTap: _toggleMic,
                ),
                const SizedBox(width: 12),
                _RoundButton(
                  icon: _camOn
                      ? Icons.videocam_rounded
                      : Icons.videocam_off_rounded,
                  off: !_camOn,
                  label: _camOn ? 'Turn camera off' : 'Turn camera on',
                  onTap: _audioOnly ? null : _toggleCam,
                ),
                const SizedBox(width: 12),
                _RoundButton(
                  icon: Icons.cameraswitch_rounded,
                  label: 'Switch camera',
                  onTap: (_audioOnly || !_camOn) ? null : _switchCamera,
                ),
                const SizedBox(width: 12),
                _RoundButton(
                  icon: _speakerOn
                      ? Icons.volume_up_rounded
                      : Icons.volume_off_rounded,
                  off: !_speakerOn,
                  label: _speakerOn ? 'Mute speaker' : 'Unmute speaker',
                  onTap: _toggleSpeaker,
                ),
                const SizedBox(width: 12),
                _RoundButton(
                    icon: Icons.call_end_rounded,
                    danger: true,
                    label: 'Leave call',
                    onTap: _confirmLeave),
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _summary() {
    final spent = _finalDuration ?? Duration.zero;
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Container(
          padding: const EdgeInsets.all(24),
          decoration: BoxDecoration(
              color: Colors.white, borderRadius: BorderRadius.circular(10)),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              CircleAvatar(
                radius: 28,
                backgroundColor: context.palette.brandSoft,
                child: const Icon(Icons.check_rounded,
                    color: AppTheme.success, size: 30),
              ),
              const SizedBox(height: 14),
              const Text('Consultation ended',
                  style: TextStyle(fontWeight: FontWeight.w600, fontSize: 15)),
              const SizedBox(height: 6),
              if (_endedBy != null && _endedBy != (_isDoctor ? 'doctor' : 'patient'))
                Padding(
                  padding: const EdgeInsets.only(bottom: 6),
                  child: Text(
                    '${_endedBy == 'system' ? 'The call' : _other} ended the call.',
                    textAlign: TextAlign.center,
                    style: const TextStyle(fontWeight: FontWeight.w600),
                  ),
                ),
              Text(
                'You were in the room for ${Fmt.duration(spent)}.',
                textAlign: TextAlign.center,
                style: const TextStyle(color: AppTheme.inkSoft),
              ),
              const SizedBox(height: 8),
              Text(
                _isDoctor
                    ? 'Record the session outcome on the appointment page to complete it.'
                    : 'Your doctor will record the outcome. You can find this visit under History.',
                textAlign: TextAlign.center,
                style: const TextStyle(color: AppTheme.inkSoft, fontSize: 13),
              ),
              const SizedBox(height: 18),
              if (_isDoctor) ...[
                BusyButton(
                  label: _notesSaved ? 'Edit consultation notes' : 'Take notes',
                  icon: Icons.edit_note_rounded,
                  secondary: true,
                  onPressed: _openNotes,
                ),
                const SizedBox(height: 10),
              ],
              BusyButton(
                label: _isDoctor ? 'Record outcome' : 'Back to appointment',
                onPressed: () => context.pop(),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The floating "Take Notes" pill: role gradient, note icon and label (a check once notes were saved).
class _TakeNotesButton extends StatelessWidget {
  const _TakeNotesButton({required this.saved, required this.onTap});

  final bool saved;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final p = context.palette;
    return Semantics(
      button: true,
      label: saved ? 'Edit consultation notes' : 'Take notes',
      excludeSemantics: true,
      child: Material(
        color: Colors.transparent,
        child: InkWell(
          borderRadius: BorderRadius.circular(99),
          onTap: onTap,
          child: Ink(
            padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 12),
            decoration: BoxDecoration(
              gradient: p.signature,
              borderRadius: BorderRadius.circular(99),
              border: Border.all(color: Colors.white.withValues(alpha: 0.5)),
              boxShadow: const [
                BoxShadow(
                    color: Color(0x66000000),
                    blurRadius: 14,
                    offset: Offset(0, 6)),
              ],
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(saved ? Icons.task_alt_rounded : Icons.edit_note_rounded,
                    color: Colors.white, size: 22),
                const SizedBox(width: 8),
                Text(
                  saved ? 'Notes saved' : 'Take Notes',
                  style: const TextStyle(
                      color: Colors.white,
                      fontWeight: FontWeight.w600,
                      fontSize: 14),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Network quality as signal bars plus a text label (never colour alone).
class _QualityBadge extends StatelessWidget {
  const _QualityBadge({required this.level});

  final int level;

  @override
  Widget build(BuildContext context) {
    final (icon, label, color) = switch (level) {
      4 => (
          Icons.signal_cellular_alt_rounded,
          'Excellent connection',
          const Color(0xFF34D399)
        ),
      3 => (
          Icons.signal_cellular_alt_rounded,
          'Good connection',
          const Color(0xFF34D399)
        ),
      2 => (
          Icons.signal_cellular_alt_2_bar_rounded,
          'Poor connection',
          const Color(0xFFFBBF24)
        ),
      1 => (
          Icons.signal_cellular_alt_1_bar_rounded,
          'Very poor connection',
          const Color(0xFFFB7185)
        ),
      _ => (
          Icons.signal_cellular_alt_rounded,
          'Checking connection',
          Colors.white38
        ),
    };
    return Semantics(
      label: label,
      child: Tooltip(message: label, child: Icon(icon, color: color)),
    );
  }
}

class _Chip extends StatelessWidget {
  const _Chip({required this.icon, required this.text});

  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
        decoration: BoxDecoration(
          color: AppTheme.callBackground.withValues(alpha: 0.75),
          borderRadius: BorderRadius.circular(99),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 16, color: Colors.white),
            const SizedBox(width: 6),
            Text(text,
                style: const TextStyle(color: Colors.white, fontSize: 12)),
          ],
        ),
      );
}

class _RoundButton extends StatelessWidget {
  const _RoundButton({
    required this.icon,
    required this.label,
    required this.onTap,
    this.off = false,
    this.danger = false,
    this.size = 56,
  });

  final IconData icon;
  final String label;
  final VoidCallback? onTap;
  final bool off;
  final bool danger;
  final double size;

  @override
  Widget build(BuildContext context) => Semantics(
        button: true,
        enabled: onTap != null,
        toggled: off,
        label: label,
        excludeSemantics: true,
        child: Tooltip(
          message: label,
          child: InkWell(
            customBorder: const CircleBorder(),
            onTap: onTap,
            child: Opacity(
              opacity: onTap == null ? 0.4 : 1,
              child: Container(
                width: size,
                height: size,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: (danger || off) ? AppTheme.danger : Colors.white24,
                ),
                child: Icon(icon, color: Colors.white, size: size * 0.46),
              ),
            ),
          ),
        ),
      );
}
