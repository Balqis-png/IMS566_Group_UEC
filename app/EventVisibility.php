<?php

namespace App;

enum EventVisibility: string
{
    case Public = 'public';
    case UiTmOnly = 'uitm_only';
    case BranchOnly = 'branch_only';
    case PublicAndUiTm = 'public_uitm';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'Public',
            self::UiTmOnly => 'UiTM Only',
            self::BranchOnly => 'Branch Only',
            self::PublicAndUiTm => 'Public & UiTM',
        };
    }

    /** @return array<int, string> */
    public static function participantEligibleValues(): array
    {
        return [self::Public->value, self::UiTmOnly->value, self::PublicAndUiTm->value];
    }

    /** @return array<int, string> */
    public static function discoveryValues(bool $canDiscoverUiTmOnly): array
    {
        return $canDiscoverUiTmOnly
            ? [self::Public->value, self::UiTmOnly->value, self::PublicAndUiTm->value]
            : [self::Public->value, self::PublicAndUiTm->value];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        $labels = [];

        foreach (self::cases() as $visibility) {
            $labels[$visibility->value] = $visibility->label();
        }

        return $labels;
    }
}
