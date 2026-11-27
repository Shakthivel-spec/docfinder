import 'package:doctor_core/doctor_core.dart' show Specialty;
import 'package:doctor_app/core/providers.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/catalog.dart';

void main() {
  late ScriptedCatalog catalog;
  late ProviderContainer container;
  final originalTtl = specialtiesTtl;

  setUp(() {
    catalog = ScriptedCatalog(allDoctors: testDoctors, allSpecialties: testSpecialties);
    container = ProviderContainer(overrides: [catalogRepositoryProvider.overrideWithValue(catalog)]);
    addTearDown(container.dispose);
  });
  tearDown(() => specialtiesTtl = originalTtl);

  test('specialties are fetched once and kept while screens come and go', () async {
    var sub = container.listen(specialtiesProvider, (_, __) {});
    await container.read(specialtiesProvider.future);
    sub.close(); // every screen left: an autoDispose provider would be dropped here

    sub = container.listen(specialtiesProvider, (_, __) {});
    final list = await container.read(specialtiesProvider.future);
    sub.close();

    expect(list, hasLength(testSpecialties.length));
    expect(catalog.specialtyCalls, 1);
  });

  test('data older than the TTL is fetched again when a screen listens again', () async {
    var sub = container.listen(specialtiesProvider, (_, __) {});
    await container.read(specialtiesProvider.future);
    sub.close();

    specialtiesTtl = Duration.zero;
    await Future<void>.delayed(const Duration(milliseconds: 5));
    sub = container.listen(specialtiesProvider, (_, __) {});
    await container.read(specialtiesProvider.future);
    sub.close();

    expect(catalog.specialtyCalls, 2);
  });

  test('a failed fetch is not remembered: the next listener retries', () async {
    var fail = true;
    final flaky = _Flaky(() => fail, catalog);
    final c = ProviderContainer(overrides: [catalogRepositoryProvider.overrideWithValue(flaky)]);
    addTearDown(c.dispose);

    var sub = c.listen(specialtiesProvider, (_, __) {});
    await Future<void>.delayed(Duration.zero);
    expect(c.read(specialtiesProvider).hasError, isTrue);
    sub.close(); // the failure is not kept alive: once nobody listens the provider is disposed
    await Future<void>.delayed(Duration.zero);

    fail = false;
    sub = c.listen(specialtiesProvider, (_, __) {});
    await Future<void>.delayed(Duration.zero);
    expect(await c.read(specialtiesProvider.future), isNotEmpty);
    sub.close();
  });

  test('DoctorFilter: equal filters are equal, key ignores text case, withX keeps the rest', () {
    final a = DoctorFilter.empty.withQuery('  Asha ').withSpecialty(3).withSort('fee_asc');
    expect(a.query, 'Asha');
    expect(a.specialtyId, 3);
    expect(a.sort, 'fee_asc');
    expect(a.isActive, isTrue);
    expect(DoctorFilter.empty.isActive, isFalse);
    expect(a.withSpecialty(null).query, 'Asha');
    expect(a == DoctorFilter.empty.withQuery('Asha').withSpecialty(3).withSort('fee_asc'), isTrue);
    expect(a.key, DoctorFilter.empty.withQuery('ASHA').withSpecialty(3).withSort('fee_asc').key);
    expect(a.withSpecialty(4).key, isNot(a.key));
  });
}

class _Flaky extends ScriptedCatalog {
  _Flaky(this.shouldFail, ScriptedCatalog base)
      : super(allDoctors: base.allDoctors, allSpecialties: base.allSpecialties);

  final bool Function() shouldFail;

  @override
  Future<List<Specialty>> specialties() async {
    if (shouldFail()) throw StateError('offline');
    return allSpecialties;
  }
}
