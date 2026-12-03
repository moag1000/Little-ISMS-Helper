<?php

declare(strict_types=1);

namespace App\Doctrine\Dql;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/**
 * `JSON_TEXT(u.roles) LIKE :x` — a JSON column read as text.
 *
 * MySQL/MariaDB store `json` as text, so LIKE works on it; PostgreSQL's `json` type has no LIKE
 * (and no equality, so no DISTINCT), it needs a cast. One function instead of platform checks in every query.
 */
final class JsonText extends FunctionNode
{
    private Node $expression;

    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);
        $this->expression = $parser->StringPrimary();
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }

    public function getSql(SqlWalker $sqlWalker): string
    {
        $sql = $this->expression->dispatch($sqlWalker);

        return $sqlWalker->getConnection()->getDatabasePlatform() instanceof PostgreSQLPlatform
            ? sprintf('CAST(%s AS TEXT)', $sql)
            : $sql;
    }
}
