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

namespace Instride\Bundle\PimcoreAiToolsBundle\Controller;

use Instride\Bundle\PimcoreAiToolsBundle\Services\ConfigurationService;
use Instride\Bundle\PimcoreAiToolsBundle\Services\PromptService;
use Pimcore\Controller\Controller;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class PromptController extends Controller
{
    private PromptService $promptService;
    private ConfigurationService $configurationService;

    /**
     * Maximum accepted length of the user supplied text on this public endpoint,
     * to cap the prompt size (and provider cost) an anonymous caller can trigger.
     * Configurable via pimcore_ai_tools.public_text_max_length.
     */
    private int $maxTextLength;

    public function __construct(
        PromptService $promptService,
        ConfigurationService $configurationService,
        #[Autowire(param: 'pimcore_ai_tools.public_text_max_length')]
        int $maxTextLength = 20000,
    ) {
        $this->promptService = $promptService;
        $this->configurationService = $configurationService;
        $this->maxTextLength = $maxTextLength;
    }

    public function textAction(Request $request): JsonResponse
    {
        $id = $request->get('id');
        $text = $request->get('text');
        $type = $request->get('type');
        $promptType = $request->get('promptType');

        // This public endpoint only serves the frontend AI helper. The object and
        // editable prompt types are backend-only and live behind the admin firewall.
        if (!\in_array($type, ['frontend', 'frontend-refinement'], true)) {
            return $this->json(['error' => 'Unsupported prompt type'], Response::HTTP_FORBIDDEN);
        }

        if (($text !== null && !\is_string($text)) || ($promptType !== null && !\is_string($promptType))) {
            return $this->json(['error' => 'Invalid request'], Response::HTTP_BAD_REQUEST);
        }

        if (\is_string($text) && \mb_strlen($text) > $this->maxTextLength) {
            return $this->json(['error' => 'Input text too long'], Response::HTTP_BAD_REQUEST);
        }

        $configuration = $this->getConfiguration((string) $type, (string) $promptType, $request);
        if ($configuration === []) {
            return $this->json(['error' => 'No prompt configuration found'], Response::HTTP_NOT_FOUND);
        }

        $prompt = $configuration['prompt'] . $text;

        try {
            $result = $this->promptService->getText($configuration['provider'], $prompt, $configuration['options']);
        } catch (\Throwable $e) {
            // Do not leak provider/internal exception details on the public endpoint
            return $this->json(['error' => 'AI provider request failed'], Response::HTTP_BAD_GATEWAY);
        }

        return $this->json([
            'result' => $result,
            'id' => $id,
        ]);
    }

    private function getConfiguration(string $type, string $promptType, Request $request): array
    {
        $name = $request->get('name');
        if (!\is_string($name)) {
            return [];
        }

        if ($type === 'frontend') {
            return $this->configurationService->getFrontendConfiguration(
                $name,
                $promptType,
            );
        }

        if ($type === 'frontend-refinement') {
            return $this->configurationService->getFrontendConfiguration(
                $name,
                $promptType,
                true,
            );
        }

        return [];
    }
}
