<?php
declare(strict_types=1);

namespace Exqpay\Auth\Customer\OAuth;

interface OAuthHttpClient
{
    /** @param array<string,string> $headers @param array<string,string> $form */
    public function postForm(string $url, array $form, array $headers = []): array;

    /** @return array<string,mixed> */
    public function getJson(string $url, array $headers = []): array;
}
