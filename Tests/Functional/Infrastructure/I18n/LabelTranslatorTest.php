<?php

declare(strict_types=1);

namespace Neos\Api\Tests\Functional\Infrastructure\I18n;

use Neos\Api\Infrastructure\I18n\Label;
use Neos\Api\Infrastructure\I18n\LabelTranslator;
use Neos\Flow\Tests\FunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;

class LabelTranslatorTest extends FunctionalTestCase
{
    protected function tearDown(): void
    {
        $this->labelTranslator()->reset();
        parent::tearDown();
    }

    #[Test]
    public function translatesToTheBestMatchingLanguageOfTheHeader(): void
    {
        $this->labelTranslator()->useAcceptLanguage('xx, de-AT;q=0.9, en;q=0.8');

        self::assertSame('Abbrechen', Label::translate('Neos.Neos:Main:cancel'));
        self::assertSame('de', (string)$this->labelTranslator()->usedLocale());
    }

    #[Test]
    public function translatesToTheDefaultLocaleWithoutAHeader(): void
    {
        $this->labelTranslator()->useAcceptLanguage('');

        self::assertSame('Cancel', Label::translate('Neos.Neos:Main:cancel'));
    }

    #[Test]
    public function translatesToTheDefaultLocaleOutsideOfARequest(): void
    {
        self::assertSame('Cancel', Label::translate('Neos.Neos:Main:cancel'));
    }

    #[Test]
    public function fallsBackToTheDefaultLocaleForEmptyTranslations(): void
    {
        // Neos.Demo's French source only has the English text, without a target
        $this->labelTranslator()->useAcceptLanguage('fr');

        self::assertSame('Language', Label::translate('Neos.Demo:Main:contentDimensions.language'));
    }

    #[Test]
    public function keepsTextsAndUntranslatedIds(): void
    {
        $this->labelTranslator()->useAcceptLanguage('de');

        self::assertSame('Deutsch', Label::translate('Deutsch'));
        self::assertSame('Neos.Neos:Main:doesNotExist', Label::translate('Neos.Neos:Main:doesNotExist'));
        self::assertNull(Label::translate(''));
        self::assertNull(Label::translate(null));
    }

    #[Test]
    public function tellsTheLocaleOnlyOnceALabelWasTranslatedAndForgetsItOnReset(): void
    {
        $this->labelTranslator()->useAcceptLanguage('de');
        self::assertNull($this->labelTranslator()->usedLocale());

        Label::translate('Neos.Neos:Main:cancel');
        self::assertSame('de', (string)$this->labelTranslator()->usedLocale());

        $this->labelTranslator()->reset();
        self::assertNull($this->labelTranslator()->usedLocale());
        self::assertSame('Cancel', Label::translate('Neos.Neos:Main:cancel'));
    }

    private function labelTranslator(): LabelTranslator
    {
        return $this->objectManager->get(LabelTranslator::class);
    }
}
