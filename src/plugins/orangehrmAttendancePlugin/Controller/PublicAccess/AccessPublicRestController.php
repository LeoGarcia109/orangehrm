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

namespace OrangeHRM\Attendance\Controller\PublicAccess;

use OrangeHRM\Attendance\Exception\AccessRuleException;
use OrangeHRM\Attendance\Service\Access\AccessRules;
use OrangeHRM\Attendance\Service\Access\AccessService;
use OrangeHRM\Attendance\Service\Access\OnboardingService;
use OrangeHRM\Core\Api\V2\Exception\BadRequestException;
use OrangeHRM\Core\Api\V2\Exception\NotImplementedException;
use OrangeHRM\Core\Api\V2\Exception\RecordNotFoundException;
use OrangeHRM\Core\Api\V2\Request;
use OrangeHRM\Core\Api\V2\Response;
use OrangeHRM\Core\Api\V2\Validator\ParamRuleCollection;
use OrangeHRM\Core\Controller\PublicControllerInterface;
use OrangeHRM\Core\Controller\Rest\V2\AbstractRestController;

/**
 * BR (025): o cadastro pelo link.
 *
 * GET  .../brAcesso/{token}/api                         primeiro nome e regras
 * POST .../brAcesso/{token}/api {step: check, cpf, birthday}
 * POST .../brAcesso/{token}/api {step: complete, cpf, birthday, password,
 *                               passwordAgain, pin, pinAgain, selfie}
 *
 * O token e' a credencial inteira (sem sessao, sem CSRF). Todo link que nao
 * serve responde o mesmo 404.
 */
class AccessPublicRestController extends AbstractRestController implements PublicControllerInterface
{
    private ?AccessService $service = null;

    protected function handleGetRequest(Request $request): Response
    {
        return new Response($this->service()->publicState($this->openLink($request)));
    }

    /**
     * BR (027): admissao. Cada passo confere de novo CPF (+ nascimento, se a
     * ficha tiver) -- o link sozinho nao basta.
     */
    private function onboarding(array $link, $body, callable $str): ?Response
    {
        $step = $body->get('step');
        if (!in_array($step, ['onboarding_state', 'onboarding_save', 'onboarding_doc', 'onboarding_submit'], true)) {
            return null;
        }
        if ($link['purpose'] !== AccessRules::PURPOSE_ONBOARDING) {
            throw new BadRequestException('Pedido invalido.');
        }
        $employee = $this->service()->checkIdentity($link, $str($body->get('cpf')), $str($body->get('birthday')));
        $onboarding = new OnboardingService();
        $empNumber = $employee->getEmpNumber();
        switch ($step) {
            case 'onboarding_save':
                $data = $body->get('data');
                return new Response($onboarding->saveDraft($empNumber, is_array($data) ? $data : []));
            case 'onboarding_doc':
                return new Response($onboarding->uploadDoc(
                    $empNumber,
                    (string)$str($body->get('code')),
                    $str($body->get('filename')),
                    $str($body->get('content'))
                ));
            case 'onboarding_submit':
                return new Response($onboarding->submit($empNumber, $body->get('acceptPrivacy') === true));
            default:
                return new Response($onboarding->stateFor($empNumber));
        }
    }

    protected function handlePostRequest(Request $request): Response
    {
        $link = $this->openLink($request);
        $body = $request->getBody();
        $str = static fn ($v) => is_string($v) ? $v : null;
        try {
            $onboarding = $this->onboarding($link, $body, $str);
            if ($onboarding !== null) {
                return $onboarding;
            }
            if ($body->get('step') === 'check') {
                $this->service()->checkIdentity($link, $str($body->get('cpf')), $str($body->get('birthday')));
                return new Response(['ok' => true]);
            }
            if ($body->get('step') === 'complete') {
                return new Response($this->service()->complete(
                    $link,
                    $str($body->get('cpf')),
                    $str($body->get('birthday')),
                    (string)$str($body->get('password')),
                    (string)$str($body->get('passwordAgain')),
                    (string)$str($body->get('pin')),
                    (string)$str($body->get('pinAgain')),
                    $str($body->get('selfie'))
                ));
            }
        } catch (AccessRuleException $e) {
            throw new BadRequestException($e->getMessage());
        }
        throw new BadRequestException('Pedido invalido.');
    }

    protected function handlePutRequest(Request $request): Response
    {
        throw new NotImplementedException();
    }

    protected function handleDeleteRequest(Request $request): Response
    {
        throw new NotImplementedException();
    }

    private function openLink(Request $request): array
    {
        $link = $this->service()->findOpenLink((string)$request->getAttributes()->get('token', ''));
        if ($link === null) {
            throw new RecordNotFoundException('Este link nao esta mais ativo. Peca um novo ao RH.');
        }
        return $link;
    }

    private function service(): AccessService
    {
        return $this->service ??= new AccessService();
    }

    protected function initGetValidationRule(Request $request): ?ParamRuleCollection
    {
        return null;
    }

    protected function initPostValidationRule(Request $request): ?ParamRuleCollection
    {
        return null;
    }

    protected function initPutValidationRule(Request $request): ?ParamRuleCollection
    {
        return null;
    }

    protected function initDeleteValidationRule(Request $request): ?ParamRuleCollection
    {
        return null;
    }
}
