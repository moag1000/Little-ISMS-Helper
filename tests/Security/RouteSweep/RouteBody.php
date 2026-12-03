<?php

declare(strict_types=1);

namespace App\Tests\Security\RouteSweep;

use Symfony\Component\Form\Util\StringUtil;

/**
 * The body a sweep sends with a write verb (T3): an empty POST never submits a form, so a form built with
 * `csrf_protection => false` or a handler that trusts `isSubmitted()` alone stayed green. The body carries a few
 * generic fields at the top and, for every FormType the controller names (`XType::class`), the same fields under
 * the form's block prefix. It is not meant to validate, only to make the form submitted.
 */
final class RouteBody
{
    private const array FIELDS = ['name' => 'sweep', 'title' => 'sweep', 'status' => 'sweep', 'description' => 'sweep'];

    /**
     * @param array{route: \Symfony\Component\Routing\Route, class: class-string, method: string} $target
     * @return array<string, mixed>
     */
    public static function for(array $target): array
    {
        $body = ['sweep' => '1'] + self::FIELDS;
        $file = (new \ReflectionClass($target['class']))->getFileName();
        $source = $file === false ? '' : (string) file_get_contents($file);
        if (preg_match_all('/\b(\w+Type)::class/', $source, $m) > 0) {
            foreach (array_unique($m[1]) as $short) {
                $class = self::resolve($source, $target['class'], $short);
                if ($class !== null) {
                    $body[StringUtil::fqcnToBlockPrefix($class) ?? $short] = self::FIELDS;
                }
            }
        }

        return $body;
    }

    private static function resolve(string $source, string $controller, string $short): ?string
    {
        if (preg_match('/^use\s+([\w\\\\]+\\\\' . preg_quote($short, '/') . ');/m', $source, $m) === 1) {
            return $m[1];
        }
        $namespace = substr($controller, 0, (int) strrpos($controller, '\\'));
        $candidate = $namespace . '\\' . $short;

        return class_exists($candidate) ? $candidate : null;
    }
}
