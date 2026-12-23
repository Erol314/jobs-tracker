<?php

namespace App\Mail\Gmail;

use RuntimeException;

/** Google refused access: the owner has to connect Gmail again. */
class GmailAuthFailed extends RuntimeException {}
