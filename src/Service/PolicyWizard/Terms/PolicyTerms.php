<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard\Terms;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * The open words of the policies and what they mean (config/policy_parameters/terms.yaml): time words with a value
 * the organisation sets, plus the words with a fixed meaning (modal verbs, "laufend"). Their values live in the
 * parameter store like every other policy value; this class only knows the words, so the contract test can find a
 * time word nobody defined and the profile can refuse a value that breaks the order (sofort ≤ zeitnah).
 */
final class PolicyTerms
{
    /**
     * Words with a fixed meaning, defined in the Leitlinie without a number. Same shape as a term: canonical word and
     * synonyms per language.
     *
     * @var array<string, array{words: array<string, string>, forms?: array<string, list<string>>, synonyms: array<string, list<string>>, legal_term?: bool}>
     */
    public const array MEANINGS = [
        'continuously' => [
            'words' => ['de' => 'laufend', 'en' => 'continuously'],
            'forms' => ['en' => ['continuous']],
            'synonyms' => ['de' => ['kontinuierlich', 'fortlaufend', 'ständig'], 'en' => ['ongoing', 'continual']],
        ],
        'on_time' => [
            'words' => ['de' => 'fristgerecht', 'en' => 'on time'],
            'synonyms' => ['de' => ['zeitgerecht', 'fristgemäß'], 'en' => []],
        ],
        'event_driven' => [
            'words' => ['de' => 'anlassbezogen', 'en' => 'event-driven'],
            'synonyms' => ['de' => ['ad hoc'], 'en' => ['ad hoc']],
        ],
        // Legal term "ohne schuldhaftes Zögern" (§ 121 Abs. 1 Satz 1 BGB): what is culpable depends on the case, so
        // the ISMS sets no number for it — a fixed number of hours would be a second, wrong definition.
        'without_delay' => [
            'words' => ['de' => 'unverzüglich', 'en' => 'without undue delay'],
            'synonyms' => [
                'de' => ['umgehend', 'ohne schuldhaftes Zögern', 'ohne Verzögerung', 'baldmöglichst', 'schnellstmöglich', 'so bald wie möglich'],
                'en' => ['without delay', 'promptly', 'as soon as possible', 'as soon as practicable'],
            ],
            'legal_term' => true,
        ],
        'appropriate' => [
            'words' => ['de' => 'angemessen', 'en' => 'appropriate'],
            'synonyms' => ['de' => [], 'en' => []],
            'legal_term' => true,
        ],
    ];

    /**
     * Fixed terms of a norm or a law that contain an open word but are not a period: "kontinuierliche Verbesserung"
     * (ISO 27001 clause 10.1, ISO 22301 clause 10.2), "continual improvement", "Personen, die ständig mit der
     * automatisierten Verarbeitung beschäftigt sind" (BDSG, appointment of the data protection officer),
     * "kontinuierliche Authentifizierung" and "unmittelbare Anbieter" (NIS-2 Art. 21(2)(j) and (d)), the data protection
     * officer who "berichtet unmittelbar" to top management. They keep the wording of their source; a policy text may
     * use them, the synonym count leaves them out.
     *
     * @var array<string, list<string>> locale => regex without delimiters
     */
    public const array FIXED_PHRASES = [
        'de' => [
            '(kontinuierlich|fortlaufend)\\p{L}*\\s+(Verbesserung|verbesser\\p{L}*)',
            '(kontinuierlich|fortlaufend)\\s+(zu\\s+)?verbessert?\\p{L}*',
            '(kontinuierlich|fortlaufend)\\p{L}*\\s+Aufrechterhaltung\\s+und\\s+Verbesserung',
            'ständig\\s+mit\\s+(der\\s+)?automatisierte[nr]?\\s+Verarbeitung',
            'kontinuierlich\\p{L}*\\s+Authentifizierung\\p{L}*',
            'unmittelbar\\p{L}*\\s+Anbieter\\p{L}*',
            'berichtet\\s+unmittelbar',
        ],
        'en' => [
            'continual(ly)?\\s+improv\\p{L}*',
            'continual\\s+maintenance\\s+and\\s+improvement',
            'ongoing\\s+confidentiality',
        ],
    ];

    private const int HOURS_PER_WORKING_DAY = 8;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $terms = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%/config/policy_parameters/terms.yaml')]
        private readonly string $file,
    ) {
    }

    /** @return array<string, array<string, mixed>> parameter key => definition (with words, synonyms, unit) */
    public function all(): array
    {
        if ($this->terms === null) {
            $parsed = Yaml::parseFile($this->file);
            $this->terms = \is_array($parsed) ? $parsed : [];
        }

        return $this->terms;
    }

    /**
     * Every word a policy may use for an open period or quality, as a regex alternative per word, mapped to the
     * term it belongs to and whether it is the canonical word.
     *
     * @return list<array{term: string, word: string, canonical: bool}>
     */
    public function words(string $locale): array
    {
        $out = [];
        foreach ($this->all() + self::MEANINGS as $term => $definition) {
            $word = $definition['words'][$locale] ?? null;
            if (\is_string($word)) {
                $out[] = ['term' => (string) $term, 'word' => $word, 'canonical' => true];
            }
            foreach ($definition['forms'][$locale] ?? [] as $form) {
                $out[] = ['term' => (string) $term, 'word' => (string) $form, 'canonical' => true];
            }
            foreach ($definition['synonyms'][$locale] ?? [] as $synonym) {
                $out[] = ['term' => (string) $term, 'word' => (string) $synonym, 'canonical' => false];
            }
        }

        return $out;
    }

    /** The text without the fixed terms of norms and laws ({@see self::FIXED_PHRASES}). */
    public static function withoutFixedPhrases(string $text, string $locale): string
    {
        foreach (self::FIXED_PHRASES[$locale] ?? [] as $phrase) {
            $text = (string) preg_replace('/\\b' . $phrase . '/iu', ' ', $text);
        }

        return $text;
    }

    /**
     * Legal terms ("unverzüglich", "angemessen") keep their legal meaning and carry no internal value.
     *
     * @return list<string> term keys
     */
    public function legalTerms(): array
    {
        return array_keys(array_filter(
            $this->all() + self::MEANINGS,
            static fn (array $definition): bool => ($definition['legal_term'] ?? false) === true,
        ));
    }

    /**
     * Regex that finds a word in a text. German words also in inflected forms ("sofortige", "unverzügliche");
     * English words as written, so "regular" does not also find "regularly".
     */
    public static function pattern(string $word, string $locale = 'de'): string
    {
        // Texts not yet cleaned up spell "regelmaessig": the umlaut and its transliteration both count.
        $quoted = strtr(preg_quote($word, '/'), ['ä' => '(?:ä|ae)', 'ö' => '(?:ö|oe)', 'ü' => '(?:ü|ue)', 'ß' => '(?:ß|ss)']);
        $end = $locale === 'de' && !str_contains($word, ' ') ? '\p{L}*' : '\b';

        return '/\b' . $quoted . $end . '/iu';
    }

    /**
     * Terms whose value is longer than the term it must not exceed, e.g. "sofort" set to 48 h while
     * "zeitnah" is 5 working days (40 h). A basic rule that breaks at a specific one is a contradiction an auditor finds.
     *
     * @param array<string, mixed> $resolved parameter key => value (missing keys use the default)
     *
     * @return list<array{term: string, limit: string}>
     */
    public function orderViolations(array $resolved): array
    {
        $violations = [];
        foreach ($this->all() as $key => $definition) {
            $limit = $definition['stricter_than'] ?? null;
            if (!\is_string($limit) || !isset($this->all()[$limit])) {
                continue;
            }
            if ($this->hours($key, $resolved) > $this->hours($limit, $resolved)) {
                $violations[] = ['term' => (string) $key, 'limit' => $limit];
            }
        }

        return $violations;
    }

    /** @param array<string, mixed> $resolved */
    private function hours(string $key, array $resolved): int
    {
        $definition = $this->all()[$key];
        $value = (int) ($resolved[$key] ?? $definition['default'] ?? 0);

        return match ($definition['unit'] ?? 'hours') {
            'working_days' => $value * self::HOURS_PER_WORKING_DAY,
            'months' => $value * 730,
            default => $value,
        };
    }
}
