<?php
declare(strict_types=1);
namespace TinyCat\Core\Files;

/** Expected rejection of document input, distinct from operational failures. */
final class InvalidDocument extends \RuntimeException {}
