<?php

declare(strict_types=1);

/**
 * instride.
 *
 * LICENSE
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that is distributed with this source code.
 *
 * @copyright Copyright (c) 2024 instride AG (https://instride.ch)
 */

namespace Instride\Bundle\PimcoreAiToolsBundle\Controller\Admin;

use Instride\Bundle\PimcoreAiToolsBundle\Services\ConfigurationService;
use Instride\Bundle\PimcoreAiToolsBundle\Services\PromptService;
use Pimcore\Controller\UserAwareController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Backend prompt generation for the WYSIWYG data-object field and the document editable.
 * Mounted under /admin, so the Pimcore admin firewall applies; access additionally
 * requires the "pimcore_ai_tools" permission.
 */
final class PromptController extends UserAwareController
{
    private PromptService $promptService;
    private ConfigurationService $configurationService;

    public function __construct(PromptService $promptService, ConfigurationService $configurationService)
    {
        $this->promptService = $promptService;
        $this->configurationService = $configurationService;
    }

    public function textAction(Request $request): JsonResponse
    {
        // Deliberately only the global "pimcore_ai_tools" permission is checked here: the
        // prompt is built from a per-class/field configuration, not from a specific object
        // or document instance, so there is no element to run isAllowed() against. See PR.
        $this->checkPermission('pimcore_ai_tools');

        $id = $request->get('id');
        $text = $request->get('text');
        $type = $request->get('type');
        $promptType = $request->get('promptType');

        if ($text !== null && !\is_string($text)) {
            return $this->json(['error' => 'Invalid text'], Response::HTTP_BAD_REQUEST);
        }

        $configuration = $this->getConfiguration((string) $type, (string) $promptType, $request);
        if ($configuration === []) {
            return $this->json(['error' => 'No prompt configuration found'], Response::HTTP_NOT_FOUND);
        }

        $prompt = $configuration['prompt'] . $text;
        $result = $this->promptService->getText($configuration['provider'], $prompt, $configuration['options']);

        return $this->json([
            'result' => $result,
            'id' => $id,
        ]);
    }

    private function getConfiguration(string $type, string $promptType, Request $request): array
    {
        if ($type === 'object') {
            return $this->configurationService->getObjectConfiguration(
                (string) $request->get('class'),
                (string) $request->get('field'),
                $promptType,
            );
        }

        if ($type === 'editable') {
            return $this->configurationService->getEditableConfiguration(
                (string) $request->get('areabrick'),
                (string) $request->get('editable'),
                $promptType,
            );
        }

        return [];
    }
}
