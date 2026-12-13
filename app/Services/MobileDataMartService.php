<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MobileDataMartService
{
    public function listings(string $network, ?string $cursor = null): array
    {
        $query = ['network' => $network, 'limit' => 20];

        if ($cursor !== null) {
            $query['cursor'] = $cursor;
        }

        $response = $this->client('catalogue_key')->get('listings', $query);
        $page = $this->readObject($response, 'listings');

        return [
            'listings' => $page,
            'nextCursor' => $response->json('nextCursor'),
        ];
    }

    public function purchaseData(
        string $listingId,
        string $phone,
        string $requestId
    ): array {
        $response = $this->client('orders_key')
            ->withHeaders(['Idempotency-Key' => $requestId])
            ->post('orders', [
                'listingId' => $listingId,
                'recipientPhone' => $phone,
                'reference' => $requestId,
            ]);

        return $this->readObject($response, 'order');
    }

    public function order(string $orderId): array
    {
        $response = $this->client('orders_key')
            ->get('orders/'.rawurlencode($orderId));

        return $this->readObject($response, 'order');
    }

    private function client(string $keyName): PendingRequest
    {
        $key = trim((string) config("mobile_data_mart.{$keyName}"));

        if ($key === '') {
            throw new RuntimeException("Mobile Data Mart {$keyName} is missing.");
        }

        return Http::baseUrl('https://mobiledatamart.ng/api/v1/')
            ->withToken($key)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(10)
            ->timeout(20);
    }

    private function readObject(
        \Illuminate\Http\Client\Response $response,
        string $field
    ): array {
        if (! $response->successful()) {
            throw new RuntimeException(
                'Mobile Data Mart returned HTTP '.$response->status().'.'
            );
        }

        $data = $response->json($field);

        if (! is_array($data)) {
            throw new RuntimeException(
                "Mobile Data Mart returned an invalid {$field} response."
            );
        }

        return $data;
    }
}