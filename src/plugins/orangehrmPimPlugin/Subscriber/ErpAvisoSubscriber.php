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

namespace OrangeHRM\Pim\Subscriber;

use OrangeHRM\Core\Traits\LoggerTrait;
use OrangeHRM\Core\Traits\Service\ConfigServiceTrait;
use OrangeHRM\Framework\Event\AbstractEventSubscriber;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Throwable;

/**
 * BR (Seu Posto): o gatilho Orange -> ERP.
 *
 * Depois que uma escrita do PIM ou das unidades deu certo (POST/PUT/PATCH/DELETE
 * em /api/v2/pim/... ou /api/v2/admin/subunits...), avisa o ERP em
 *   POST <br.erp_aviso.url>   (padrao https://erp.seuposto.app/api/rh/orange/aviso)
 * com X-Erp-Tempo e X-Erp-Assinatura = base64url(HMAC-SHA256(segredo,
 * "POST /rh/orange/aviso " . tempo)), o segredo do login unico
 * (br.erp_entrada.segredo). O aviso nao leva dado: o ERP le as pessoas por
 * GET /br/erp/pessoas (ErpPessoasController), como na conferencia diaria.
 *
 * Roda no fim da requisicao e espera no maximo 2 s; se o ERP nao responder,
 * a conferencia diaria do ERP pega a mudanca. O segredo nunca vai para log.
 */
class ErpAvisoSubscriber extends AbstractEventSubscriber
{
    use ConfigServiceTrait;
    use LoggerTrait;

    public const CHAVE_URL = 'br.erp_aviso.url';
    public const URL_PADRAO = 'https://erp.seuposto.app/api/rh/orange/aviso';

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => [['onTerminateEvent', 0]]];
    }

    public function onTerminateEvent(TerminateEvent $event): void
    {
        $request = $event->getRequest();
        $status = $event->getResponse()->getStatusCode();
        if (!self::mudaPessoas($request->getMethod(), $request->getPathInfo(), $status)) {
            return;
        }
        try {
            $this->avisar();
        } catch (Throwable $e) {
            $this->getLogger()->warning('Aviso ao ERP falhou: ' . get_class($e));
        }
    }

    /** Escrita que deu certo no cadastro de pessoas ou de unidades. */
    public static function mudaPessoas(string $metodo, string $caminho, int $status): bool
    {
        if ($status < 200 || $status >= 300 || !in_array($metodo, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return false;
        }
        return (bool)preg_match('#^/api/v2/(pim|admin/subunits)(/|$)#', $caminho);
    }

    private function avisar(): void
    {
        $dao = $this->getConfigService()->getConfigDao();
        $segredo = (string)$dao->getValue('br.erp_entrada.segredo');
        if (strlen($segredo) < 32) {
            return;
        }
        $url = (string)($dao->getValue(self::CHAVE_URL) ?: self::URL_PADRAO);
        $tempo = (string)time();
        $assinatura = rtrim(strtr(base64_encode(
            hash_hmac('sha256', 'POST /rh/orange/aviso ' . $tempo, $segredo, true)
        ), '+/', '-_'), '=');
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => '',
            CURLOPT_HTTPHEADER => ['X-Erp-Tempo: ' . $tempo, 'X-Erp-Assinatura: ' . $assinatura],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 2,
        ]);
        curl_exec($curl);
        $codigo = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if ($codigo !== 202) {
            $this->getLogger()->warning('Aviso ao ERP respondeu ' . $codigo);
        }
    }
}
