<?php

declare(strict_types=1);

namespace App\Tests\Instance\Probe;

/** What a probe found: failures (red), notes (numbers for the nightly delta) and the matrix it measured. */
final class Result
{
    /** @var list<string> */
    private array $failures = [];
    /** @var array<string, int|float|string> */
    private array $numbers = [];
    /** @var array<string, mixed> */
    private array $matrix = [];

    public function __construct(private readonly string $probe)
    {
    }

    public function fail(string $message): void
    {
        $this->failures[] = $message;
    }

    public function number(string $key, int|float|string $value): void
    {
        $this->numbers[$key] = $value;
    }

    /** @param array<string, mixed> $matrix */
    public function matrix(array $matrix): void
    {
        $this->matrix = $matrix;
    }

    public function failureCount(): int
    {
        return count($this->failures);
    }

    public function write(string $dir): void
    {
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($dir . '/' . $this->probe . '.json', json_encode([
            'probe' => $this->probe,
            'ok' => $this->failures === [],
            'failures' => array_slice($this->failures, 0, 200),
            'failureCount' => count($this->failures),
            'numbers' => $this->numbers,
            'matrix' => $this->matrix,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        fwrite(STDERR, sprintf("%s: %d failures\n", $this->probe, count($this->failures)));
        foreach (array_slice($this->failures, 0, 15) as $failure) {
            fwrite(STDERR, '  - ' . $failure . "\n");
        }
    }
}
