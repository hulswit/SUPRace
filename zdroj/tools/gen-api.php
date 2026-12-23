<?php
/** Vygeneruje web/shared/api.gen.ts (typy vstupů a výstupů všech funkcí API) z popisu v modulech app/src/Api. */
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use Sup\Api\Kernel;
use Sup\Api\Schema;

$out = "// Vygenerováno: php tools/gen-api.php – neupravovat ručně.\n/* eslint-disable */\n\nexport interface Api {\n";
foreach (Kernel::fns() as $name => $def) {
    $out .= "  $name: { args: " . Schema::tsObject($def['args']) . '; ret: ' . $def['ret'] . "; write: " . ($def['write'] ? 'true' : 'false') . " };\n";
}
$out .= "}\n\nexport type Fn = keyof Api;\nexport type Args<F extends Fn> = Api[F]['args'];\nexport type Ret<F extends Fn> = Api[F]['ret'];\n";
$target = dirname(__DIR__) . '/web/shared/api.gen.ts';
if (!is_file($target) || file_get_contents($target) !== $out) file_put_contents($target, $out);
echo "api.gen.ts: " . count(Kernel::fns()) . " funkcí\n";
