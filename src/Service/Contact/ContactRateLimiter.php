<?php

declare(strict_types=1);

namespace App\Service\Contact;

use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final readonly class ContactRateLimiter
{
    /**
     * @see https://www.cloudflare.com/ips/
     */
    private const CLOUDFLARE_RANGES = [
        '173.245.48.0/20',
        '103.21.244.0/22',
        '103.22.200.0/22',
        '103.31.4.0/22',
        '141.101.64.0/18',
        '108.162.192.0/18',
        '190.93.240.0/20',
        '188.114.96.0/20',
        '197.234.240.0/22',
        '198.41.128.0/17',
        '162.158.0.0/15',
        '104.16.0.0/13',
        '104.24.0.0/14',
        '172.64.0.0/13',
        '131.0.72.0/22',
        '2400:cb00::/32',
        '2606:4700::/32',
        '2803:f800::/32',
        '2405:b500::/32',
        '2405:8100::/32',
        '2a06:98c0::/29',
        '2c0f:f248::/32',
    ];

    public function __construct(
        private RateLimiterFactoryInterface $contactFormLimiter,
    ) {
    }

    /**
     * Counts one message for this visitor, and tells whether it may be sent.
     */
    public function accept(Request $request): bool
    {
        // An IPv6 subscriber owns a whole /64: counting single addresses would limit nobody.
        $key = IpUtils::anonymize($this->resolveVisitorIp($request), 0, 8);

        return $this->contactFormLimiter->create($key)->consume()->isAccepted();
    }

    private function resolveVisitorIp(Request $request): string
    {
        $ip = $request->getClientIp() ?? '0.0.0.0';

        // Anyone reaching the server directly can forge this header: only Cloudflare is believed.
        if (!IpUtils::checkIp($ip, self::CLOUDFLARE_RANGES)) {
            return $ip;
        }

        $visitorIp = filter_var($request->headers->get('CF-Connecting-IP'), \FILTER_VALIDATE_IP);

        return false === $visitorIp ? $ip : $visitorIp;
    }
}
