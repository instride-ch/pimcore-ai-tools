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
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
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
    private HtmlSanitizerInterface $wysiwygSanitizer;

    public function __construct(
        PromptService $promptService,
        ConfigurationService $configurationService,
        #[Autowire(service: 'html_sanitizer.sanitizer.pimcore.wysiwyg_sanitizer')]
        HtmlSanitizerInterface $wysiwygSanitizer,
    ) {
        $this->promptService = $promptService;
        $this->configurationService = $configurationService;
        $this->wysiwygSanitizer = $wysiwygSanitizer;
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

        if (($text !== null && !\is_string($text))
            || ($type !== null && !\is_string($type))
            || ($promptType !== null && !\is_string($promptType))) {
            return $this->json(['error' => 'Invalid request'], Response::HTTP_BAD_REQUEST);
        }

        $configuration = $this->getConfiguration((string) $type, (string) $promptType, $request);
        if ($configuration === []) {
            return $this->json(['error' => 'No prompt configuration found'], Response::HTTP_NOT_FOUND);
        }

        $prompt = $configuration['prompt'] . $text;
        $result = $this->promptService->getText($configuration['provider'], $prompt, $configuration['options']);

        return $this->json([
            'result' => $this->sanitizeHtml((string) $result),
            'id' => $id,
        ]);
    }

    /**
     * Sanitize AI generated HTML before it is inserted into the WYSIWYG editor via
     * editable.innerHTML, which executes in the admin origin (defence against a prompt
     * injection steering the model to emit active content). Reuses Pimcore's own WYSIWYG
     * sanitizer so the allowlist matches what Pimcore applies when the field is saved.
     */
    private function sanitizeHtml(string $html): string
    {
        return $this->wysiwygSanitizer->sanitize($html);
    }

    private function getConfiguration(string $type, string $promptType, Request $request): array
    {
        if ($type === 'object') {
            $class = $request->get('class');
            $field = $request->get('field');
            if (!\is_string($class) || !\is_string($field)) {
                return [];
            }

            return $this->configurationService->getObjectConfiguration($class, $field, $promptType);
        }

        if ($type === 'editable') {
            $areabrick = $request->get('areabrick');
            $editable = $request->get('editable');
            if (!\is_string($areabrick) || !\is_string($editable)) {
                return [];
            }

            return $this->configurationService->getEditableConfiguration($areabrick, $editable, $promptType);
        }

        return [];
    }
}
