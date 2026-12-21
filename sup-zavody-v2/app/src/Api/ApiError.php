<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\I18n;

/** Chyba API s jednotným kódem; text se přeloží podle jazyka požadavku. fields = chyby u jednotlivých polí. */
final class ApiError extends \RuntimeException
{
    public const HTTP = ['AUTH' => 401, 'CSRF' => 403, 'FORBIDDEN' => 403, 'NOT_FOUND' => 404, 'CONFLICT' => 409, 'VALIDATION' => 422,
        'RATE' => 429, 'MAINTENANCE' => 503, 'OFFLINE' => 423, 'UNKNOWN_FN' => 400, 'INSTALLED' => 409, 'NOT_INSTALLED' => 409, 'SERVER' => 500];

    /** @param array<string,string> $fields */
    public function __construct(public readonly string $errCode, string $message = '', public readonly array $fields = [], public readonly array $extra = [])
    {
        parent::__construct($message !== '' ? $message : I18n::t('err.' . $errCode, $extra));
    }

    public static function of(string $code, string $msgKey = '', array $p = []): self
    {
        return new self($code, $msgKey !== '' ? I18n::t($msgKey, $p) : '', [], $p);
    }

    public function http(): int { return self::HTTP[$this->errCode] ?? 400; }
}
