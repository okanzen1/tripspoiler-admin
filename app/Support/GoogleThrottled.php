<?php

namespace App\Support;

use RuntimeException;

/** Google engeli (429/503): toplu çeviri durur; kaydın hatası sayılmaz (App\Support\TranslationThrottle) */
class GoogleThrottled extends RuntimeException {}
