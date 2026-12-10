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
 * BR (022): foto da batida, comprimida no aparelho.
 *
 * A foto de um celular tem 2-5 MB; o que o RH precisa e' reconhecer o rosto.
 * Reduzida para 480 px no lado maior, em JPEG 0,7, fica entre 25 e 60 KB:
 * cabe na fila offline (localStorage) e no limite do servidor
 * (attendance.br.photo.max_kb, 400 KB).
 */

export const PHOTO_MAX_SIDE = 480;
export const PHOTO_QUALITY = 0.7;

/**
 * Dimensoes reduzidas mantendo a proporcao.
 */
export function fitWithin(width, height, maxSide = PHOTO_MAX_SIDE) {
  if (!width || !height) return {width: 0, height: 0};
  const scale = Math.min(1, maxSide / Math.max(width, height));
  return {
    width: Math.round(width * scale),
    height: Math.round(height * scale),
  };
}

/**
 * Desenha a fonte (video, imagem) num canvas reduzido e devolve o data URI.
 *
 * @param {HTMLVideoElement|HTMLImageElement} source
 * @param {number} sourceWidth
 * @param {number} sourceHeight
 * @returns {string|null}
 */
export function drawToDataUrl(source, sourceWidth, sourceHeight) {
  const {width, height} = fitWithin(sourceWidth, sourceHeight);
  if (!width || !height) return null;
  const canvas = document.createElement('canvas');
  canvas.width = width;
  canvas.height = height;
  const context = canvas.getContext('2d');
  if (!context) return null;
  context.drawImage(source, 0, 0, width, height);
  return canvas.toDataURL('image/jpeg', PHOTO_QUALITY);
}

/**
 * Foto escolhida pelo campo de arquivo (aparelho sem camera no navegador):
 * le, reduz e devolve o data URI.
 *
 * @param {File} file
 * @returns {Promise<string|null>}
 */
export function fileToCompressedDataUrl(file) {
  return new Promise((resolve) => {
    if (!file) {
      resolve(null);
      return;
    }
    const url = URL.createObjectURL(file);
    const image = new Image();
    image.onload = () => {
      const result = drawToDataUrl(
        image,
        image.naturalWidth,
        image.naturalHeight,
      );
      URL.revokeObjectURL(url);
      resolve(result);
    };
    image.onerror = () => {
      URL.revokeObjectURL(url);
      resolve(null);
    };
    image.src = url;
  });
}

/**
 * Se o navegador deixa abrir a camera dentro da pagina.
 */
export function canUseCamera() {
  return Boolean(
    typeof navigator !== 'undefined' &&
      navigator.mediaDevices &&
      typeof navigator.mediaDevices.getUserMedia === 'function',
  );
}
