// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Forms of the core elements, one list per module. The page of the designer imports this file, so each element is
// registered once; the forms themselves load when an element is opened.
import { BANNER_TYPES } from '../emotion-elements-catalog/bannerTypes';
import { CATALOG_ELEMENTS } from '../emotion-elements-catalog/elements';
import { CONTENT_ELEMENTS } from '../emotion-elements-content/elements';
import { emotionRegistry } from './registry';

[...CONTENT_ELEMENTS, ...BANNER_TYPES, ...CATALOG_ELEMENTS].forEach((type) => emotionRegistry.addCoreType(type));
