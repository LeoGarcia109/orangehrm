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

/**
 * BR (022): rotulos das pendencias de ponto. Os codigos vem do servidor
 * (PunchPendencyRules); aqui so' se acha a chave de traducao.
 */

export const REASONS = [
  'FORA_DA_CERCA',
  'SEM_GPS',
  'GPS_SUSPEITO',
  'ATRASO',
  'SEM_POSTO',
  'SEM_CERCA',
];

export const JUSTIFICATIONS = [
  'ESQUECIMENTO',
  'SISTEMA_INDISPONIVEL',
  'EM_SERVICO',
  'TROCA_DE_PLANTAO',
];

export const GPS_SIGNALS = [
  'PRECISAO_IMPOSSIVEL',
  'COORDENADA_DIGITADA',
  'DESLOCAMENTO_IMPOSSIVEL',
];

export function reasonLabelKey(code) {
  return REASONS.includes(code)
    ? `attendance.fotocerca_reason_${code.toLowerCase()}`
    : 'attendance.fotocerca_other';
}

export function justificationLabelKey(code) {
  return JUSTIFICATIONS.includes(code)
    ? `attendance.fotocerca_just_${code.toLowerCase()}`
    : 'attendance.fotocerca_other';
}

export function gpsSignalLabelKey(code) {
  return GPS_SIGNALS.includes(code)
    ? `attendance.fotocerca_gps_${code.toLowerCase()}`
    : 'attendance.fotocerca_other';
}

export function statusLabelKey(status) {
  return `attendance.fotocerca_status_${String(status || '').toLowerCase()}`;
}

/**
 * Endereco da foto de uma batida (controlador PunchPhotoView).
 */
export function photoUrl(recordId, punch) {
  return `${window.appGlobal.baseUrl}/attendance/brPunchPhoto/${recordId}/${punch}`;
}

/**
 * Link do mapa para o ponto da batida.
 */
export function mapUrl(latitude, longitude) {
  if (latitude === null || latitude === undefined) return null;
  if (longitude === null || longitude === undefined) return null;
  return `https://www.google.com/maps?q=${latitude},${longitude}`;
}
