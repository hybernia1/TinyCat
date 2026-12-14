<?php
declare(strict_types=1);

namespace TinyCat\Core\Files;

/** Rejected file input; infrastructure and storage failures keep their original type. */
final class InvalidFile extends \RuntimeException
{
}
