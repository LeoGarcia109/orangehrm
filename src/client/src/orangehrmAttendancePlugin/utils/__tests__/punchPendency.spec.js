/**
 * OrangeHRM is a comprehensive Human Resource Management (HRM) System that captures
 * all the essential functionalities required for any enterprise.
 * Copyright (C) 2006 OrangeHRM Inc., http://www.orangehrm.com
 *
 * OrangeHRM is free software: you can redistribute it and/or modify it under the terms of
 * the GNU General Public License as published by the Free Software Foundation, either
 * version 3 of the License, or (at your option) any later version.
 *
 * OrangeHRM is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY;
 * without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 * See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with OrangeHRM.
 * If not, see <https://www.gnu.org/licenses/>.
 */

import {
  reasonLabelKey,
  justificationLabelKey,
  gpsSignalLabelKey,
  statusLabelKey,
  photoUrl,
  mapUrl,
} from '../punchPendency';
import {fitWithin} from '../../composables/usePunchPhoto';

describe('punchPendency', () => {
  beforeAll(() => {
    window.appGlobal = {baseUrl: '/web/index.php'};
  });

  it('maps every server code to its translation key', () => {
    expect(reasonLabelKey('FORA_DA_CERCA')).toBe(
      'attendance.fotocerca_reason_fora_da_cerca',
    );
    expect(justificationLabelKey('EM_SERVICO')).toBe(
      'attendance.fotocerca_just_em_servico',
    );
    expect(gpsSignalLabelKey('COORDENADA_DIGITADA')).toBe(
      'attendance.fotocerca_gps_coordenada_digitada',
    );
    expect(statusLabelKey('PENDING')).toBe(
      'attendance.fotocerca_status_pending',
    );
  });

  it('falls back for an unknown code instead of showing a raw key', () => {
    expect(reasonLabelKey('NOVO')).toBe('attendance.fotocerca_other');
  });

  it('builds the photo and map links', () => {
    expect(photoUrl(42, 'OUT')).toBe(
      '/web/index.php/attendance/brPunchPhoto/42/OUT',
    );
    expect(mapUrl(-14.6, -39.3)).toBe(
      'https://www.google.com/maps?q=-14.6,-39.3',
    );
    expect(mapUrl(null, -39.3)).toBeNull();
  });
});

describe('usePunchPhoto.fitWithin', () => {
  it('shrinks the longest side to 480 px and keeps the proportion', () => {
    expect(fitWithin(1920, 1080)).toEqual({width: 480, height: 270});
    expect(fitWithin(1080, 1920)).toEqual({width: 270, height: 480});
  });

  it('never enlarges a small picture', () => {
    expect(fitWithin(320, 240)).toEqual({width: 320, height: 240});
  });

  it('gives nothing for a camera that is not ready', () => {
    expect(fitWithin(0, 0)).toEqual({width: 0, height: 0});
  });
});
