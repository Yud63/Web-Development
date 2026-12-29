<?php

namespace Modules\Accounting\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use Modules\Accounting\Models\Currency;

/** Nơi duy nhất tính và làm tròn tiền (G0-2). Không dùng float. Mỗi phép tính trả về đối tượng mới. */
final class Money
{
    private function __construct(
        private readonly BigDecimal $amount,
        public readonly string $currency,
        private readonly int $precision,
    ) {}

    /** Báo lỗi nếu thừa số lẻ, không tự làm tròn. Dùng cho số người dùng nhập và số đọc từ database. */
    public static function of(mixed $amount, Currency $currency): self
    {
        $value = self::parse($amount);
        $rounded = $value->toScale($currency->precision, RoundingMode::HalfUp);
        if (! $rounded->isEqualTo($value)) {
            throw new InvalidArgumentException("{$currency->code} chỉ có {$currency->precision} số lẻ.");
        }

        return self::make($rounded, $currency->code, $currency->precision);
    }

    /** Nhân rồi làm tròn nửa lên, ví dụ quy đổi ngoại tệ sang VND theo tỷ giá (G0-3). */
    public function convert(mixed $rate, Currency $to): self
    {
        $rate = self::parse($rate, 8);
        if (! $rate->isPositive()) {
            throw new InvalidArgumentException('Tỷ giá phải lớn hơn 0.');
        }
        $value = $this->amount->multipliedBy($rate)->toScale($to->precision, RoundingMode::HalfUp);

        return self::make($value, $to->code, $to->precision);
    }

    public function plus(self $other): self
    {
        return self::make($this->amount->plus($this->same($other)->amount), $this->currency, $this->precision);
    }

    public function minus(self $other): self
    {
        return self::make($this->amount->minus($this->same($other)->amount), $this->currency, $this->precision);
    }

    /** -1 nếu nhỏ hơn, 0 nếu bằng, 1 nếu lớn hơn. */
    public function compare(self $other): int
    {
        return $this->amount->compareTo($this->same($other)->amount);
    }

    public function equals(self $other): bool
    {
        return $this->compare($other) === 0;
    }

    /** Chuỗi 4 số lẻ để lưu vào cột decimal(20,4). */
    public function toDatabase(): string
    {
        return (string) $this->amount->toScale(4);
    }

    /** Dạng đọc trên màn hình, ví dụ 1.500.000. */
    public function format(): string
    {
        [$whole, $decimals] = array_pad(explode('.', (string) $this->amount->abs()), 2, null);

        return ($this->amount->isNegative() ? '-' : '')
            .preg_replace('/\B(?=(\d{3})+$)/', '.', $whole)
            .($decimals === null ? '' : ",$decimals");
    }

    public function __toString(): string
    {
        return (string) $this->amount;
    }

    private static function parse(mixed $amount, int $decimals = 4): BigDecimal
    {
        // Nhận float rồi báo lỗi ngay, vì PHP có thể tự đổi float thành chuỗi mà không báo.
        if (! is_int($amount) && ! is_string($amount)
            || ! preg_match('/^-?\d{1,16}(\.\d{1,'.$decimals.'})?$/D', (string) $amount)) {
            throw new InvalidArgumentException('Số tiền phải là số nguyên hoặc chuỗi số, không dùng float.');
        }

        return BigDecimal::of($amount);
    }

    private static function make(BigDecimal $amount, string $currency, int $precision): self
    {
        if ($amount->abs()->isGreaterThanOrEqualTo('10000000000000000')) {
            throw new InvalidArgumentException('Số tiền vượt giới hạn decimal(20,4).');
        }

        return new self($amount, $currency, $precision);
    }

    private function same(self $other): self
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException("Không tính chung {$this->currency} với {$other->currency}.");
        }

        return $other;
    }
}
