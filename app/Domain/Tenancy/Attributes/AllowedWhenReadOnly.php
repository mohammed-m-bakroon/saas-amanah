<?php

namespace App\Domain\Tenancy\Attributes;

use Attribute;

/**
 * FR-10: this Livewire component (or action) still works while the charity is read-only.
 * Use it for billing (so the charity can pay) and for actions that change nothing stored
 * (adding a form row, clearing a search).
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final class AllowedWhenReadOnly {}
