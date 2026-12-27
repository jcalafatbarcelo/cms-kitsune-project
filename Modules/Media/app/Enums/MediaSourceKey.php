<?php

namespace Modules\Media\Enums;

enum MediaSourceKey: string
{
    case Default = 'default';
    case Sm = 'sm';
    case M = 'm';
    case T = 't';
    case Nm = 'nm';
    case Nt = 'nt';
    case D1 = 'd1';
    case D2 = 'd2';
    case D3 = 'd3';
    case Xl = 'xl';
    case None = 'none';

    public function isDefault(): bool
    {
        return $this === self::Default;
    }

    public function isNone(): bool
    {
        return $this === self::None;
    }

    public function isBreakpoint(): bool
    {
        return ! $this->isDefault() && ! $this->isNone();
    }

    public function mediaQuery(): ?string
    {
        return match ($this) {
            self::Sm => '(max-width: 320px)',
            self::M => '(max-width: 767.98px)',
            self::T => '(min-width: 768px) and (max-width: 1024.98px)',
            self::Nm => '(min-width: 768px)',
            self::Nt => '(min-width: 1025px)',
            self::D1 => '(min-width: 1025px) and (max-width: 1279.98px)',
            self::D2 => '(min-width: 1280px) and (max-width: 1619.98px)',
            self::D3 => '(min-width: 1620px)',
            self::Xl => '(min-width: 1920px)',
            self::Default, self::None => null,
        };
    }

    public function defaultPriority(): ?int
    {
        return match ($this) {
            self::Sm => 10,
            self::M => 20,
            self::T => 30,
            self::D1 => 40,
            self::D2 => 50,
            self::Xl => 60,
            self::D3 => 70,
            self::Nt => 80,
            self::Nm => 90,
            self::None => 100,
            self::Default => null,
        };
    }

    /** @return list<self> */
    public static function contentOptions(): array
    {
        return [self::Sm, self::M, self::T, self::Nm, self::Nt, self::D1, self::D2, self::D3, self::Xl, self::None];
    }

    /** @return list<self> */
    public static function breakpoints(): array
    {
        return [self::Sm, self::M, self::T, self::Nm, self::Nt, self::D1, self::D2, self::D3, self::Xl];
    }
}
