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

namespace OrangeHRM\Authentication\Controller;

use OrangeHRM\Admin\Traits\Service\UserServiceTrait;
use OrangeHRM\Authentication\Exception\AuthenticationException;
use OrangeHRM\Authentication\Service\LoginService;
use OrangeHRM\Authentication\Traits\Service\AuthenticationServiceTrait;
use OrangeHRM\Core\Authorization\Service\HomePageService;
use OrangeHRM\Core\Controller\AbstractController;
use OrangeHRM\Core\Controller\PublicControllerInterface;
use OrangeHRM\Core\Traits\Auth\AuthUserTrait;
use OrangeHRM\Core\Traits\CacheTrait;
use OrangeHRM\Core\Traits\Service\ConfigServiceTrait;
use OrangeHRM\Core\Traits\ServiceContainerTrait;
use OrangeHRM\Entity\User;
use OrangeHRM\Framework\Http\RedirectResponse;
use OrangeHRM\Framework\Http\Request;
use OrangeHRM\Framework\Http\Response;
use OrangeHRM\Framework\Http\Session\Session;
use OrangeHRM\Framework\Services;
use Throwable;

/**
 * BR (Seu Posto): o login unico vindo do ERP (Ponto e Pessoas).
 *
 * O ERP assina um passe  base64url(JSON {v, email, iat, exp, jti}) . base64url(HMAC-SHA256)
 * com o segredo de hs_hr_config `br.erp_entrada.segredo`, e o navegador o
 * traz por POST (campo `passe`; nunca na URL, para nao cair no log). Aqui:
 * assinatura, validade de ate' 60 s, uso unico pelo `jti`, e o usuario cujo
 * nome e' o e-mail. A sessao que ja' existia no navegador, de quem for, e'
 * encerrada antes: quem entra e' sempre quem esta' no ERP.
 *
 * Do lado do ERP: apps/api/src/modules/rh/domain/passe-orange.ts.
 */
class ErpEntradaController extends AbstractController implements PublicControllerInterface
{
    use AuthUserTrait;
    use ServiceContainerTrait;
    use AuthenticationServiceTrait;
    use UserServiceTrait;
    use ConfigServiceTrait;
    use CacheTrait;

    public const CHAVE_SEGREDO = 'br.erp_entrada.segredo';
    private const VALIDADE_MAXIMA = 120;
    private const FOLGA_RELOGIO = 30;

    public function handle(Request $request)
    {
        try {
            $dados = $this->conferirPasse((string)$request->request->get('passe', ''));
        } catch (Throwable $e) {
            return $this->aviso(
                'O acesso expirou',
                'Feche o Ponto e Pessoas e abra de novo pelo ERP.',
                403
            );
        }

        /** @var User|null $user */
        $user = $this->getUserService()->geUserDao()->getUserByUserName($dados['email']);
        if (!$user instanceof User || $user->isDeleted()) {
            return $this->aviso(
                'Você ainda não tem acesso ao RH',
                'Peça ao administrador para liberar o seu usuário (' . htmlspecialchars($dados['email']) . ').',
                403
            );
        }

        /** @var Session $session */
        $session = $this->getContainer()->get(Services::SESSION);
        $session->invalidate();

        try {
            $this->getAuthenticationService()->setCredentialsForUser($user);
        } catch (AuthenticationException $e) {
            return $this->aviso('Não foi possível entrar no RH', 'O seu usuário no RH está desativado ou sem ficha.', 403);
        }
        $this->getAuthUser()->setIsAuthenticated(true);
        (new LoginService())->addOIDCLogin($user);

        return $this->redirect((new HomePageService())->getHomePagePath());
    }

    /**
     * @return array{email: string, jti: string, exp: int}
     */
    private function conferirPasse(string $passe): array
    {
        $segredo = (string)$this->getConfigService()->getConfigDao()->getValue(self::CHAVE_SEGREDO);
        if (strlen($segredo) < 32) {
            throw new \RuntimeException('segredo');
        }
        $partes = explode('.', $passe);
        if (count($partes) !== 2) {
            throw new \RuntimeException('formato');
        }
        [$corpo, $assinatura] = $partes;
        $esperada = rtrim(strtr(base64_encode(hash_hmac('sha256', $corpo, $segredo, true)), '+/', '-_'), '=');
        if (!hash_equals($esperada, $assinatura)) {
            throw new \RuntimeException('assinatura');
        }
        $dados = json_decode(base64_decode(strtr($corpo, '-_', '+/')), true);
        $agora = time();
        if (!is_array($dados) || ($dados['v'] ?? null) !== 1 || empty($dados['email']) || empty($dados['jti'])
            || !is_int($dados['iat'] ?? null) || !is_int($dados['exp'] ?? null)
            || $dados['exp'] < $agora || $dados['iat'] > $agora + self::FOLGA_RELOGIO
            || $dados['exp'] - $dados['iat'] > self::VALIDADE_MAXIMA) {
            throw new \RuntimeException('validade');
        }
        $item = $this->getCache()->getItem('br.erp_entrada.jti.' . preg_replace('/[^A-Za-z0-9_-]/', '', $dados['jti']));
        if ($item->isHit()) {
            throw new \RuntimeException('repetido');
        }
        $item->set(true);
        $item->expiresAfter(self::VALIDADE_MAXIMA + self::FOLGA_RELOGIO);
        $this->getCache()->save($item);
        return ['email' => strtolower(trim($dados['email'])), 'jti' => $dados['jti'], 'exp' => $dados['exp']];
    }

    private function aviso(string $titulo, string $texto, int $status): Response
    {
        $response = $this->getResponse();
        $response->setStatusCode($status);
        $response->headers->set('Content-Type', 'text/html; charset=UTF-8');
        $response->headers->set('Cache-Control', 'no-store');
        $response->setContent(
            '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1"><title>RH</title>'
            . '<style>html,body{height:100%;margin:0;background:#f0f0f5}body{display:grid;place-items:center;'
            . 'font:500 13px/1.5 "Instrument Sans",ui-sans-serif,system-ui,sans-serif;color:rgba(60,60,67,.78);text-align:center}'
            . 'b{display:block;font:700 17px/1.3 Archivo,ui-sans-serif,system-ui,sans-serif;color:#1d1d1f;margin-bottom:6px}</style>'
            . '</head><body><p><b>' . htmlspecialchars($titulo) . '</b>' . htmlspecialchars($texto) . '</p></body></html>'
        );
        return $response;
    }
}
