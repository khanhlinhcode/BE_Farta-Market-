<?php

namespace App\Services\Chat;

use RuntimeException;

/** The model stopped on its token limit, so its structured output cannot be trusted or parsed. */
final class ChatProviderTruncatedException extends RuntimeException {}
