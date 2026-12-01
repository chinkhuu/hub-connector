<?php

namespace Chinkhuu\HubConnector;

use DateTimeInterface;

/**
 * The descriptive part of an exported row.
 *
 * The id, amount, occurred-at and updated-at values are not set here: the
 * connector takes them from the columns the stream declares.
 */
final class Transaction
{
    /**
     * @param  string  $status  Normalized state of the row: "paid", "pending", "failed", "cancelled", "expired", "refunded" or "recorded".
     * @param  string|null  $currency  ISO currency code; the site default is used when null.
     * @param  string|null  $product  What was sold, such as "iq" or "mbti".
     * @param  string|null  $provider  Payment provider, such as "qpay".
     * @param  string|null  $providerRef  The provider's own identifier for the payment.
     * @param  DateTimeInterface|string|null  $createdAt  When the row was created, in the app timezone.
     * @param  array<string, scalar|null>  $attributes  Extra dimensions for breakdowns; no personal data.
     * @param  string|null  $customerEmail  Email of whoever the row is billed to, so the hub can find the row for support.
     * @param  string|null  $customerPhone  Phone number of whoever the row is billed to.
     */
    public function __construct(
        public readonly string $status = 'paid',
        public readonly ?string $currency = null,
        public readonly ?string $product = null,
        public readonly ?string $provider = null,
        public readonly ?string $providerRef = null,
        public readonly DateTimeInterface|string|null $createdAt = null,
        public readonly array $attributes = [],
        public readonly ?string $customerEmail = null,
        public readonly ?string $customerPhone = null,
    ) {}
}
