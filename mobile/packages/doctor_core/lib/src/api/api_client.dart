import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';

import '../models/json.dart';
import 'api_exception.dart';

typedef TokenProvider = Future<String?> Function();

/// Thin JSON client for the Laravel REST API (`/api/v1`).
///
/// * attaches the bearer token on every call,
/// * maps every failure to [ApiException],
/// * calls [onUnauthorized] when the server rejects the token (expired/revoked/deactivated).
class ApiClient {
  ApiClient({
    required String baseUrl,
    required TokenProvider tokenProvider,
    this.onUnauthorized,
    Dio? dio,
  })  : _tokenProvider = tokenProvider,
        _dio = dio ?? Dio() {
    _dio.options
      ..baseUrl = _normalise(baseUrl)
      ..connectTimeout = const Duration(seconds: 10)
      ..receiveTimeout = const Duration(seconds: 25)
      ..sendTimeout = const Duration(seconds: 25)
      ..responseType = ResponseType.json
      ..headers = {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      };
  }

  final Dio _dio;
  final TokenProvider _tokenProvider;

  /// Invoked on HTTP 401 for authenticated calls. Not invoked for sign-in failures.
  void Function()? onUnauthorized;

  String get baseUrl => _dio.options.baseUrl;

  /// `https://host` or `https://host/api/v1` both become `https://host/api/v1/`.
  static String _normalise(String url) {
    var u = url.trim();
    while (u.endsWith('/')) {
      u = u.substring(0, u.length - 1);
    }
    if (!u.endsWith('/api/v1')) u = '$u/api/v1';
    return '$u/';
  }

  Future<Map<String, dynamic>> get(String path,
          {Map<String, dynamic>? query}) =>
      _send('GET', path, query: query);

  Future<Map<String, dynamic>> post(String path,
          {Object? body, Map<String, String>? headers}) =>
      _send('POST', path, body: body, headers: headers);

  Future<Map<String, dynamic>> put(String path, {Object? body}) =>
      _send('PUT', path, body: body);

  Future<Map<String, dynamic>> patch(String path, {Object? body}) =>
      _send('PATCH', path, body: body);

  Future<Map<String, dynamic>> delete(String path, {Object? body}) =>
      _send('DELETE', path, body: body);

  /// Uploads one file as multipart/form-data (the profile photo). Same auth and error mapping as every other call.
  Future<Map<String, dynamic>> postFile(
    String path, {
    required String field,
    required List<int> bytes,
    required String filename,
  }) async {
    final token = await _tokenProvider();
    try {
      final response = await _dio.post<Object?>(
        path.startsWith('/') ? path.substring(1) : path,
        data: FormData.fromMap({field: MultipartFile.fromBytes(bytes, filename: filename)}),
        options: Options(headers: {if (token != null && token.isNotEmpty) 'Authorization': 'Bearer $token'}),
      );
      final data = response.data;
      return data is Map<String, dynamic> ? data : <String, dynamic>{};
    } on DioException catch (e) {
      final error = _map(e);
      if (error.isUnauthorized && token != null) onUnauthorized?.call();
      throw error;
    }
  }

  /// A binary GET (the consultation PDF). Authenticated like every other call; errors come back as the same
  /// [ApiException]s, decoded from the JSON error body the server sends.
  Future<ApiDownload> download(String path,
      {Map<String, dynamic>? query}) async {
    final token = await _tokenProvider();
    try {
      final response = await _dio.get<List<int>>(
        path.startsWith('/') ? path.substring(1) : path,
        queryParameters: query,
        options: Options(
          responseType: ResponseType.bytes,
          headers: {
            'Accept': 'application/pdf, application/json',
            if (token != null && token.isNotEmpty)
              'Authorization': 'Bearer $token',
          },
        ),
      );
      final disposition = response.headers.value('content-disposition') ?? '';
      final name = RegExp(r'filename="?([^";]+)"?')
          .firstMatch(disposition)
          ?.group(1);
      return ApiDownload(
        bytes: Uint8List.fromList(response.data ?? const []),
        filename: name,
        contentType: response.headers.value('content-type'),
      );
    } on DioException catch (e) {
      final error = _map(e);
      if (error.isUnauthorized && token != null) onUnauthorized?.call();
      throw error;
    }
  }

  Future<Map<String, dynamic>> _send(
    String method,
    String path, {
    Map<String, dynamic>? query,
    Object? body,
    Map<String, String>? headers,
  }) async {
    final token = await _tokenProvider();
    final requestHeaders = <String, String>{
      ...?headers,
      if (token != null && token.isNotEmpty) 'Authorization': 'Bearer $token',
    };

    try {
      final response = await _dio.request<Object?>(
        path.startsWith('/') ? path.substring(1) : path,
        data: body,
        queryParameters: query,
        options: Options(
            method: method,
            headers: requestHeaders,
            contentType: body == null ? null : Headers.jsonContentType),
      );
      final data = response.data;
      return data is Map<String, dynamic> ? data : <String, dynamic>{};
    } on DioException catch (e) {
      final error = _map(e);
      if (error.isUnauthorized && requestHeaders.containsKey('Authorization')) {
        onUnauthorized?.call();
      }
      throw error;
    }
  }

  ApiException _map(DioException e) {
    final response = e.response;
    if (response == null) {
      return switch (e.type) {
        DioExceptionType.connectionTimeout ||
        DioExceptionType.sendTimeout ||
        DioExceptionType.receiveTimeout =>
          const ApiException.timeout(),
        _ => const ApiException.network(),
      };
    }

    Object? data = response.data;
    // A binary request's error body arrives as bytes: decode it so the message is the server's, not a fallback.
    if (data is List<int>) {
      try {
        data = jsonDecode(utf8.decode(data));
      } catch (_) {
        data = null;
      }
    }
    final map = data is Map<String, dynamic> ? data : const <String, dynamic>{};

    final errorBlock = map['error'];
    final code = errorBlock is Map<String, dynamic>
        ? errorBlock['code'] as String?
        : null;

    final fieldErrors = <String, List<String>>{};
    final errors = map['errors'];
    if (errors is Map<String, dynamic>) {
      errors.forEach((field, messages) {
        if (messages is List) {
          fieldErrors[field] = messages.map((m) => m.toString()).toList();
        }
      });
    }

    final status = response.statusCode ?? 0;
    // A bare 5xx body is never shown: it is server wording ("Server Error", exception text), not something a patient
    // or doctor can act on. The exceptions are deliberate, user-facing 5xx answers that carry a specific error code
    // (for example `payments_unavailable`); the generic `server_error` code is replaced by our own friendly text.
    final deliberate = errorBlock is Map<String, dynamic> && code != null && code != 'server_error';
    final serverMessage = status >= 500 && !deliberate ? null : map['message'] as String?;
    return ApiException(
      statusCode: status,
      message: serverMessage ?? _fallbackMessage(status),
      code: code,
      fieldErrors: fieldErrors,
      existingId: errorBlock is Map<String, dynamic> ? errorBlock.integerOrNull('id') : null,
      details: errorBlock is Map<String, dynamic> && errorBlock['details'] is Map<String, dynamic>
          ? errorBlock['details'] as Map<String, dynamic>
          : const {},
    );
  }

  static String _fallbackMessage(int status) {
    if (status == 429) {
      return 'Too many attempts. Please wait a moment and try again.';
    }
    if (status >= 500) {
      return "We're temporarily unable to load this information. Please try again.";
    }
    return 'Something went wrong. Please try again.';
  }
}

/// A downloaded file: its bytes, the server's suggested file name and its content type.
class ApiDownload {
  const ApiDownload({required this.bytes, this.filename, this.contentType});

  final Uint8List bytes;
  final String? filename;
  final String? contentType;
}
