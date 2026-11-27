import 'json.dart';

/// One page of a paginated list (Laravel resource collections: `{ data: [...], meta: {...} }`).
class Paged<T> {
  const Paged(
      {required this.items,
      required this.currentPage,
      required this.lastPage,
      required this.total});

  factory Paged.fromJson(Json json, T Function(Json) parse) {
    final meta = json.obj('meta') ?? const {};
    return Paged(
      items: json.objects('data').map(parse).toList(),
      currentPage: meta.integer('current_page', 1),
      lastPage: meta.integer('last_page', 1),
      total: meta.integer('total', json.objects('data').length),
    );
  }

  final List<T> items;
  final int currentPage;
  final int lastPage;
  final int total;

  bool get hasMore => currentPage < lastPage;
}
