<?php

namespace App\Mail;

use RuntimeException;

/** The mail provider refused access for good (revoked or expired grant, wrong credentials): the owner must reconnect. */
class MailAuthFailed extends RuntimeException {}
