<?php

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

namespace OrangeHRM\Attendance\Service;

use DateTimeInterface;

/**
 * BR: sinais de que a localizacao da batida nao veio do GPS do aparelho.
 *
 * O navegador nao diz se a posicao e' falsa: o que da para fazer e' olhar
 * sinais que um GPS de verdade quase nunca produz. Cada sinal sozinho
 * manda a batida para pendencia (o gestor olha a foto e decide); nenhum
 * recusa no modo pendencia.
 *
 *  - PRECISAO_IMPOSSIVEL: o aparelho diz que errou menos de 1 metro. GPS de
 *    celular fica em 3 a 20 m; aplicativo de localizacao falsa costuma
 *    mandar 0 ou 1.
 *  - COORDENADA_DIGITADA: latitude e longitude com 4 casas decimais ou menos
 *    (~11 m). O navegador entrega 6 a 15 casas; coordenada com poucas casas
 *    foi escrita a mao (ex.: sensores do navegador no computador).
 *  - DESLOCAMENTO_IMPOSSIVEL: da batida anterior para esta, a pessoa teria
 *    andado mais de 5 km a mais de 200 km/h.
 *
 * Sem banco: a batida anterior chega pronta.
 */
class GpsSuspicionRules
{
    public const SIGNAL_ACCURACY = 'PRECISAO_IMPOSSIVEL';
    public const SIGNAL_TYPED = 'COORDENADA_DIGITADA';
    public const SIGNAL_TRAVEL = 'DESLOCAMENTO_IMPOSSIVEL';

    public const MIN_ACCURACY_METERS = 1.0;
    public const MAX_DECIMALS_TYPED = 4;
    public const MAX_SPEED_KMH = 200.0;
    public const MIN_TRAVEL_METERS = 5000.0;

    /**
     * @param float $latitude
     * @param float $longitude
     * @param float|null $accuracy metros, como o navegador informou
     * @param array|null $previous ['latitude' => float, 'longitude' => float, 'at' => DateTimeInterface]
     * @param DateTimeInterface $now hora desta batida
     * @return string[] sinais encontrados (vazio = nada suspeito)
     */
    public static function evaluate(
        float $latitude,
        float $longitude,
        ?float $accuracy,
        ?array $previous,
        DateTimeInterface $now
    ): array {
        $signals = [];

        if ($accuracy !== null && $accuracy < self::MIN_ACCURACY_METERS) {
            $signals[] = self::SIGNAL_ACCURACY;
        }

        if (self::decimals($latitude) <= self::MAX_DECIMALS_TYPED
            && self::decimals($longitude) <= self::MAX_DECIMALS_TYPED
        ) {
            $signals[] = self::SIGNAL_TYPED;
        }

        if ($previous !== null && isset($previous['latitude'], $previous['longitude'], $previous['at'])) {
            $meters = self::distance(
                (float)$previous['latitude'],
                (float)$previous['longitude'],
                $latitude,
                $longitude
            );
            if ($meters > self::MIN_TRAVEL_METERS) {
                $seconds = max(1, $now->getTimestamp() - $previous['at']->getTimestamp());
                $kmh = ($meters / 1000) / ($seconds / 3600);
                if ($kmh > self::MAX_SPEED_KMH) {
                    $signals[] = self::SIGNAL_TRAVEL;
                }
            }
        }

        return $signals;
    }

    /**
     * Casas decimais significativas de uma coordenada.
     */
    public static function decimals(float $value): int
    {
        $text = rtrim(sprintf('%.10F', abs($value)), '0');
        $dot = strpos($text, '.');
        if ($dot === false) {
            return 0;
        }
        return strlen($text) - $dot - 1;
    }

    /**
     * Haversine, em metros (o mesmo raio do GeofenceService).
     */
    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $deltaLat = deg2rad($lat2 - $lat1);
        $deltaLng = deg2rad($lng2 - $lng1);
        $a = sin($deltaLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($deltaLng / 2) ** 2;
        return 6371008.8 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
