<?php

namespace App\Services\Ai\Providers;

use RuntimeException;

/** The provider gave no answer to a submission: it may or may not have accepted (and billed) the request. */
class AmbiguousSubmission extends RuntimeException {}
