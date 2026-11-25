<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A reply staff write once and insert into any answer (Markdown, like the reply itself).
 */
#[Fillable(['title', 'body', 'created_by'])]
class SupportSavedReply extends Model {}
