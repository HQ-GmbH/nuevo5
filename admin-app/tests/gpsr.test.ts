// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { missingKeys } from '../src/features/gpsr/gpsr';

describe('gpsr overview', () => {
  it('maps missing details to snippet keys in a fixed order', () => {
    expect(missingKeys(['email', 'address'])).toEqual(['gpsr.missingAddress', 'gpsr.missingEmail']);
    expect(missingKeys(['responsiblePerson', 'manufacturer'])).toEqual(['gpsr.missingManufacturer', 'gpsr.missingResponsiblePerson']);
  });

  it('skips unknown values', () => {
    expect(missingKeys(['something'])).toEqual([]);
    expect(missingKeys([])).toEqual([]);
  });
});
