<?php

declare(strict_types=1);

namespace App\Logging;

final class PersonalDataMasker
{
    private const string TOKEN_KEY = 'token';

    private const string TOKEN_IN_URL = '#(/reset-password/reset/|/invitation/|/email-change/)[^/?\s"\'&]+#';

    private const string EMAIL = '/(?<![\w.%+-])([A-Za-z0-9])[\w.%+-]*@([A-Za-z0-9])[A-Za-z0-9-]*(?:\.[A-Za-z0-9-]+)*?(?:\.([A-Za-z]{2,}))?(?![\w-]|\.[A-Za-z0-9])/';

    private const string OCTET = '(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)';

    private const string IPV4 = '/(?<![\w.])((?:'.self::OCTET.'\.){3})'.self::OCTET.'(?!\w|\.\d)/';

    private const string IPV6_CANDIDATE = '/(?<![\w:.])[0-9A-Fa-f:]*:[0-9A-Fa-f:]*:[0-9A-Fa-f:]*(?:\d{1,3}(?:\.\d{1,3}){3})?(?![\w:]|\.\d)/';

    public function mask(string $text): string
    {
        $text = preg_replace(self::TOKEN_IN_URL, '${1}***', $text) ?? $text;
        $text = preg_replace_callback(
            self::EMAIL,
            static fn (array $match): string => \sprintf('%s***@%s***%s', $match[1], $match[2], isset($match[3]) ? '.'.$match[3] : ''),
            $text,
        ) ?? $text;
        $text = preg_replace_callback(self::IPV6_CANDIDATE, $this->maskIpv6(...), $text) ?? $text;

        return preg_replace(self::IPV4, '${1}0', $text) ?? $text;
    }

    /**
     * @template TKey of array-key
     *
     * @param array<TKey, mixed> $values
     *
     * @return array<TKey, mixed>
     */
    public function maskValues(array $values): array
    {
        foreach ($values as $key => $value) {
            if (self::TOKEN_KEY === $key) {
                $values[$key] = '***';
            } elseif (\is_string($value)) {
                $values[$key] = $this->mask($value);
            } elseif (\is_array($value)) {
                $values[$key] = $this->maskValues($value);
            }
        }

        return $values;
    }

    /**
     * @param array<string> $match
     */
    private function maskIpv6(array $match): string
    {
        $address = $match[0];
        $binary = false === filter_var($address, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6) ? false : inet_pton($address);
        if (false === $binary) {
            return $address;
        }

        if (str_starts_with($binary, str_repeat("\0", 10)."\xff\xff")) {
            return '::ffff:'.implode('.', [\ord($binary[12]), \ord($binary[13]), \ord($binary[14]), 0]);
        }

        return (string) inet_ntop(substr($binary, 0, 6).str_repeat("\0", 10));
    }
}
