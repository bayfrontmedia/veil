<?php

namespace Bayfront\Veil;

use RuntimeException;

/**
 * Thrown when files or sections are nested deeper than Veil::MAX_DEPTH,
 * typically because a file includes itself or a section places itself.
 */
class TemplateRecursionException extends RuntimeException
{

}
