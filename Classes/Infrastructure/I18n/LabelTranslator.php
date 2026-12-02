<?php

declare(strict_types=1);

namespace Neos\Api\Infrastructure\I18n;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\I18n\EelHelper\TranslationHelper;
use Neos\Flow\I18n\Exception\InvalidLocaleIdentifierException;
use Neos\Flow\I18n\Locale;
use Neos\Flow\I18n\Service as LocalizationService;
use Neos\Flow\I18n\Translator;
use Neos\Flow\I18n\Utility;

/**
 * Translates the labels of the Neos configuration to the language of the request, see Label
 *
 * ApiLanguageMiddleware sets the request's Accept-Language at its start and resets it at its end, and sends the
 * locale labels were translated to as the Content-Language. Its own state, not Flow's current locale: Fusion
 * rendering sets that to the content's language
 */
#[Flow\Scope('singleton')]
final class LabelTranslator
{
    private ?Locale $locale = null;

    private bool $used = false;

    public function __construct(
        private readonly LocalizationService $localizationService,
        private readonly Translator $translator,
    ) {
    }

    /**
     * Translates to the best matching language of the Accept-Language header, to the default locale without one
     */
    public function useAcceptLanguage(string $acceptLanguage): void
    {
        $this->locale = $acceptLanguage !== '' ? $this->bestMatchingLocale($acceptLanguage) : null;
        $this->used = false;
    }

    /**
     * Back to the default locale, at the end of a request
     */
    public function reset(): void
    {
        $this->locale = null;
        $this->used = false;
    }

    /**
     * A label of the configuration, which is a text or the ID of a translation ("Vendor.Package:Source:id")
     *
     * @return string|null in the default locale if the locale has no translation, as it is if neither has one, null if there is no label
     */
    public function translate(mixed $label): ?string
    {
        $this->used = true;
        if (!is_string($label) || $label === '') {
            return null;
        }
        if (preg_match(TranslationHelper::I18N_LABEL_ID_PATTERN, $label) !== 1) {
            return $label;
        }
        [$packageKey, $sourceName, $id] = explode(':', $label, 3);
        $sourceName = str_replace('.', '/', $sourceName);
        // an empty target counts as missing, Flow only falls back for missing ones
        foreach ([$this->locale(), $this->defaultLocale()] as $locale) {
            $translation = $this->translator->translateById($id, [], null, $locale, $sourceName, $packageKey);
            if ($translation !== null && $translation !== '') {
                return $translation;
            }
        }
        return $label;
    }

    /**
     * The locale labels were translated to since the request started, null if none were
     */
    public function usedLocale(): ?Locale
    {
        return $this->used ? $this->locale() : null;
    }

    private function locale(): Locale
    {
        return $this->locale ?? $this->defaultLocale();
    }

    private function defaultLocale(): Locale
    {
        return $this->localizationService->getConfiguration()->getDefaultLocale();
    }

    /**
     * Like Detector::detectLocaleFromHttpHeader(), whose locale collection is empty once the service's comes from the cache
     */
    private function bestMatchingLocale(string $acceptLanguage): ?Locale
    {
        // ordered by quality, false if there is no valid language
        foreach (Utility::parseAcceptLanguageHeader($acceptLanguage) ?: [] as $languageTag) {
            if ($languageTag === '*') {
                return null;
            }
            try {
                $locale = $this->localizationService->findBestMatchingLocale(new Locale($languageTag));
            } catch (InvalidLocaleIdentifierException) {
                continue;
            }
            if ($locale !== null) {
                return $locale;
            }
        }
        return null;
    }
}
