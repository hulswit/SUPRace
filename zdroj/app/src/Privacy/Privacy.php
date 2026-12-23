<?php
declare(strict_types=1);

namespace Sup\Privacy;

/**
 * Jediná cesta osobních údajů do výstupů: Privacy::view('person', $row, 'public', ['consent' => …]).
 * Pole, které v registru (Fields) chybí, je chyba programu – nové pole se tak nedostane ven omylem.
 */
final class Privacy
{
    /**
     * @param array{consent?: bool, entered?: bool} $ctx consent = souhlas se zveřejněním, entered = osoba je přihlášená do závodu
     */
    public static function view(string $entity, array $row, string $view, array $ctx = []): array
    {
        $def = Fields::DEF[$entity] ?? throw new \LogicException("Neznámá entita $entity");
        if (!in_array($view, Fields::VIEWS, true)) throw new \LogicException("Neznámý pohled $view");
        $out = [];
        foreach ($row as $k => $v) {
            $rule = $def[$k] ?? throw new \LogicException("Pole $entity.$k není v registru polí (Privacy\\Fields)");
            $allow = $rule[$view] ?? false;
            if ($allow === 'consent') $allow = !empty($ctx['consent']);
            elseif ($allow === 'entered') $allow = !empty($ctx['entered']);
            if ($allow === true) $out[$k] = $v;
        }
        return $out;
    }

    /** Seznam polí povolených v pohledu bez podmínek (pro SELECT). */
    public static function columns(string $entity, string $view): array
    {
        return array_keys(array_filter(Fields::DEF[$entity], fn($r) => ($r[$view] ?? false) === true));
    }
}
