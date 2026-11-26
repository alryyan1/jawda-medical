<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppCloudApiService
{
    protected string $baseUrl = 'https://graph.facebook.com';

    protected string $apiVersion = 'v22.0';

    protected ?string $accessToken;

    protected ?string $phoneNumberId;

    protected ?string $wabaId;

    public function __construct()
    {
        $this->accessToken = config('services.whatsapp_cloud.token');
        $this->phoneNumberId = config('services.whatsapp_cloud.phone_number_id');
        $this->wabaId = config('services.whatsapp_cloud.waba_id');
        $this->apiVersion = config('services.whatsapp_cloud.api_version', 'v22.0');
    }

    /**
     * Check if the WhatsApp Cloud API service is configured.
     */
    public function isConfigured(): bool
    {
        return ! empty($this->accessToken) && ! empty($this->phoneNumberId);
    }

    /**
     * Get the configured access token.
     */
    public function getAccessToken(): ?string
    {
        return $this->accessToken;
    }

    /**
     * Get the configured phone number ID.
     */
    public function getPhoneNumberId(): ?string
    {
        return $this->phoneNumberId;
    }

    /**
     * Get the configured WABA ID.
     */
    public function getWabaId(): ?string
    {
        return $this->wabaId;
    }

    /**
     * Send a text message via WhatsApp Cloud API.
     *
     * @param  string  $to  Phone number with international format (e.g., 249991961111)
     * @param  string  $text  Message text
     * @param  string|null  $accessToken  Optional access token (overrides default)
     * @param  string|null  $phoneNumberId  Optional phone number ID (overrides default)
     * @return array{success: bool, data: mixed, error?: string, message_id?: string}
     */
    public function sendTextMessage(string $to, string $text, ?string $accessToken = null, ?string $phoneNumberId = null): array
    {
        $accessToken = $accessToken ?? $this->accessToken;
        $phoneNumberId = $phoneNumberId ?? $this->phoneNumberId;
        Log::info('WhatsAppCloudApiService: Access token: '.$accessToken);

        if (! $accessToken || ! $phoneNumberId) {
            Log::error('WhatsAppCloudApiService: Service not configured.');

            return ['success' => false, 'error' => 'WhatsApp Cloud API service not configured.', 'data' => null];
        }

        if ($phoneNumberId == '1010322575491077') {
            $accessToken = 'EAAW6NIGs3xcBQp4qbUGEHol4WYmRYpbKbjWY8ZBxIalBV0psJoZA1evagLRnPKPwVIWaDZBjZCwFaFAUKcGnZBhoFQosZByzChm12UIeXQ94UVIojEXxGZCVFYVzx7Gbd6ZCYc4M18OIJwSg5idf9b2e5HVEXr7FFNuhduxOTBsTqQwmZA9ZBEYLubrAZAboVZB8rhGTR52WcZB4pSt39TLXr4X5xdZCQaSMRYtkey2oBc';
        }

        // Remove + from phone number if present (WhatsApp Cloud API expects numbers without +)
        $to = ltrim($to, '+');

        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$phoneNumberId}/messages";

        try {
            $response = Http::withToken($accessToken)
                ->asJson()
                ->post($endpoint, [
                    'messaging_product' => 'whatsapp',
                    'to' => $to,
                    'type' => 'text',
                    'text' => [
                        'body' => $text,
                    ],
                ]);

            return $this->handleResponse($response, 'Text message');
        } catch (\Exception $e) {
            Log::error('WhatsAppCloudApiService sendTextMessage Exception: '.$e->getMessage());

            return ['success' => false, 'error' => $e->getMessage(), 'data' => null];
        }
    }

    /**
     * Send a template message via WhatsApp Cloud API.
     *
     * @param  string  $to  Phone number with international format
     * @param  string  $templateName  Template name (e.g., "hello_world")
     * @param  string  $languageCode  Language code (e.g., "en_US")
     * @param  array  $components  Optional template components/parameters
     * @param  string|null  $accessToken  Optional access token (overrides default)
     * @param  string|null  $phoneNumberId  Optional phone number ID (overrides default)
     * @return array{success: bool, data: mixed, error?: string, message_id?: string}
     */
    public function sendTemplateMessage(
        string $to,
        string $templateName,
        string $languageCode = 'en_US',
        array $components = [],
        ?string $accessToken = null,
        ?string $phoneNumberId = null
    ): array {
        $accessToken = $accessToken ?? $this->accessToken;
        $phoneNumberId = $phoneNumberId ?? $this->phoneNumberId;

        if (! $accessToken || ! $phoneNumberId) {
            Log::error('WhatsAppCloudApiService: Service not configured.');

            return ['success' => false, 'error' => 'WhatsApp Cloud API service not configured.', 'data' => null];
        }

        // Remove + from phone number if present
        $to = ltrim($to, '+');

        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$phoneNumberId}/messages";

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'template',
            'template' => [
                'name' => $templateName,
                'language' => [
                    'code' => $languageCode,
                ],
            ],
        ];

        // Add components if provided
        if (! empty($components)) {
            $payload['template']['components'] = $components;
        }

        try {
            $response = Http::withOptions([
                'curl' => [
                    CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4, // Forces IPv4 resolution
                ],
            ])
                ->timeout(30) // Increases timeout to 30 seconds to prevent error 28
                ->withToken($accessToken)
                ->asJson()
                ->post($endpoint, $payload);

            return $this->handleResponse($response, 'Template message');
        } catch (\Exception $e) {
            Log::error('WhatsAppCloudApiService sendTemplateMessage Exception: '.$e->getMessage());

            return ['success' => false, 'error' => $e->getMessage(), 'data' => null];
        }
    }

    /**
     * Upload a file to WhatsApp's Media API so it can be sent by media ID,
     * for content that isn't already reachable via a public URL (e.g. a
     * freshly generated PDF).
     *
     * @param  string  $fileContent  Raw file bytes
     * @param  string  $mimeType  e.g. "application/pdf"
     * @param  string|null  $accessToken  Optional access token (overrides default)
     * @param  string|null  $phoneNumberId  Optional phone number ID (overrides default)
     * @return array{success: bool, media_id?: string, error?: string, data: mixed}
     */
    public function uploadMedia(
        string $fileContent,
        string $mimeType,
        string $filename,
        ?string $accessToken = null,
        ?string $phoneNumberId = null
    ): array {
        $accessToken = $accessToken ?? $this->accessToken;
        $phoneNumberId = $phoneNumberId ?? $this->phoneNumberId;

        if (! $accessToken || ! $phoneNumberId) {
            Log::error('WhatsAppCloudApiService: Service not configured.');

            return ['success' => false, 'error' => 'WhatsApp Cloud API service not configured.', 'data' => null];
        }

        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$phoneNumberId}/media";

        try {
            $response = Http::withToken($accessToken)
                ->attach('file', $fileContent, $filename, ['Content-Type' => $mimeType])
                ->post($endpoint, [
                    'messaging_product' => 'whatsapp',
                    'type' => $mimeType,
                ]);

            $responseData = $response->json();

            if ($response->successful() && isset($responseData['id'])) {
                return ['success' => true, 'media_id' => $responseData['id'], 'data' => $responseData];
            }

            $errorMessage = 'Failed to upload media.';
            if (isset($responseData['error']['message'])) {
                $errorMessage .= ' Error: '.$responseData['error']['message'];
            }

            Log::error("WhatsAppCloudApiService: {$errorMessage}", ['response' => $responseData]);

            return ['success' => false, 'error' => $errorMessage, 'data' => $responseData];
        } catch (\Exception $e) {
            Log::error('WhatsAppCloudApiService uploadMedia Exception: '.$e->getMessage());

            return ['success' => false, 'error' => $e->getMessage(), 'data' => null];
        }
    }

    /**
     * Uploads raw file bytes then sends them as a document, for content that
     * isn't already reachable via a public URL (e.g. a freshly generated PDF).
     *
     * @return array{success: bool, data: mixed, error?: string, message_id?: string}
     */
    public function sendDocumentBytes(
        string $to,
        string $fileContent,
        string $mimeType,
        string $filename,
        ?string $caption = null,
        ?string $accessToken = null,
        ?string $phoneNumberId = null
    ): array {
        $accessToken = $accessToken ?? $this->accessToken;
        $phoneNumberId = $phoneNumberId ?? $this->phoneNumberId;

        $upload = $this->uploadMedia($fileContent, $mimeType, $filename, $accessToken, $phoneNumberId);

        if (! $upload['success']) {
            return $upload;
        }

        $to = ltrim($to, '+');
        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$phoneNumberId}/messages";

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'document',
            'document' => [
                'id' => $upload['media_id'],
                'filename' => $filename,
            ],
        ];

        if ($caption) {
            $payload['document']['caption'] = $caption;
        }

        try {
            $response = Http::withToken($accessToken)
                ->asJson()
                ->post($endpoint, $payload);

            return $this->handleResponse($response, 'Document (uploaded)');
        } catch (\Exception $e) {
            Log::error('WhatsAppCloudApiService sendDocumentBytes Exception: '.$e->getMessage());

            return ['success' => false, 'error' => $e->getMessage(), 'data' => null];
        }
    }

    /**
     * Uploads a generated PDF and sends it as the DOCUMENT header of an
     * approved template message, with the given body text parameters filled
     * into the template's placeholders in order. Unlike sendDocumentBytes()
     * (a free-form message, only deliverable within the customer's 24-hour
     * conversation window), a template message can be sent proactively at
     * any time — the template just has to exist and show status APPROVED
     * (see createTemplate()/getTemplates()).
     *
     * @param  string[]  $bodyTextParams  Values for the template body's {{1}}, {{2}}, ... placeholders, in order
     * @return array{success: bool, data?: mixed, error?: string, message_id?: string}
     */
    public function sendDocumentViaTemplate(
        string $to,
        string $fileContent,
        string $filename,
        string $templateName,
        string $languageCode,
        array $bodyTextParams = [],
        ?string $accessToken = null
    ): array {
        $accessToken = $accessToken ?? $this->accessToken;

        $upload = $this->uploadMedia($fileContent, 'application/pdf', $filename, $accessToken);

        if (! $upload['success']) {
            return $upload;
        }

        $components = [
            [
                'type' => 'header',
                'parameters' => [
                    [
                        'type' => 'document',
                        'document' => [
                            'id' => $upload['media_id'],
                            'filename' => $filename,
                        ],
                    ],
                ],
            ],
        ];

        if (! empty($bodyTextParams)) {
            $components[] = [
                'type' => 'body',
                'parameters' => array_map(fn (string $text) => ['type' => 'text', 'text' => $text], $bodyTextParams),
            ];
        }

        return $this->sendTemplateMessage($to, $templateName, $languageCode, $components, $accessToken);
    }

    /**
     * Resolve a media ID to its (short-lived, auth-required) download URL.
     */
    public function getMediaUrl(string $mediaId, ?string $accessToken = null): ?string
    {
        $accessToken = $accessToken ?? $this->accessToken;

        if (! $accessToken) {
            Log::error('WhatsAppCloudApiService: Access token not configured.');

            return null;
        }

        try {
            $response = Http::withToken($accessToken)->get("{$this->baseUrl}/{$this->apiVersion}/{$mediaId}");

            if ($response->successful()) {
                return $response->json('url');
            }

            Log::error('WhatsAppCloudApiService getMediaUrl failed.', ['media_id' => $mediaId, 'response' => $response->json()]);

            return null;
        } catch (\Exception $e) {
            Log::error('WhatsAppCloudApiService getMediaUrl Exception: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Download media content from a URL previously resolved via getMediaUrl().
     * Requires the same bearer token, since Meta's media URLs aren't public.
     */
    public function downloadMedia(string $mediaUrl, ?string $accessToken = null): ?string
    {
        $accessToken = $accessToken ?? $this->accessToken;

        if (! $accessToken) {
            Log::error('WhatsAppCloudApiService: Access token not configured.');

            return null;
        }

        try {
            $response = Http::withToken($accessToken)->get($mediaUrl);

            return $response->successful() ? $response->body() : null;
        } catch (\Exception $e) {
            Log::error('WhatsAppCloudApiService downloadMedia Exception: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Send a document via WhatsApp Cloud API.
     *
     * @param  string  $to  Phone number with international format
     * @param  string  $documentUrl  HTTP URL to the document or media ID
     * @param  string|null  $filename  Optional filename
     * @param  string|null  $caption  Optional caption
     * @param  string|null  $accessToken  Optional access token (overrides default)
     * @param  string|null  $phoneNumberId  Optional phone number ID (overrides default)
     * @return array{success: bool, data: mixed, error?: string, message_id?: string}
     */
    public function sendDocument(
        string $to,
        string $documentUrl,
        ?string $filename = null,
        ?string $caption = null,
        ?string $accessToken = null,
        ?string $phoneNumberId = null
    ): array {
        $accessToken = $accessToken ?? $this->accessToken;
        $phoneNumberId = $phoneNumberId ?? $this->phoneNumberId;

        if (! $accessToken || ! $phoneNumberId) {
            Log::error('WhatsAppCloudApiService: Service not configured.');

            return ['success' => false, 'error' => 'WhatsApp Cloud API service not configured.', 'data' => null];
        }

        // Remove + from phone number if present
        $to = ltrim($to, '+');

        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$phoneNumberId}/messages";

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'document',
            'document' => [
                'link' => $documentUrl,
            ],
        ];

        if ($filename) {
            $payload['document']['filename'] = $filename;
        }

        if ($caption) {
            $payload['document']['caption'] = $caption;
        }

        try {
            $response = Http::withToken($accessToken)
                ->asJson()
                ->post($endpoint, $payload);

            return $this->handleResponse($response, 'Document');
        } catch (\Exception $e) {
            Log::error('WhatsAppCloudApiService sendDocument Exception: '.$e->getMessage());

            return ['success' => false, 'error' => $e->getMessage(), 'data' => null];
        }
    }

    /**
     * Send an image via WhatsApp Cloud API.
     *
     * @param  string  $to  Phone number with international format
     * @param  string  $imageUrl  HTTP URL to the image or media ID
     * @param  string|null  $caption  Optional caption
     * @param  string|null  $accessToken  Optional access token (overrides default)
     * @param  string|null  $phoneNumberId  Optional phone number ID (overrides default)
     * @return array{success: bool, data: mixed, error?: string, message_id?: string}
     */
    public function sendImage(
        string $to,
        string $imageUrl,
        ?string $caption = null,
        ?string $accessToken = null,
        ?string $phoneNumberId = null
    ): array {
        $accessToken = $accessToken ?? $this->accessToken;
        $phoneNumberId = $phoneNumberId ?? $this->phoneNumberId;

        if (! $accessToken || ! $phoneNumberId) {
            Log::error('WhatsAppCloudApiService: Service not configured.');

            return ['success' => false, 'error' => 'WhatsApp Cloud API service not configured.', 'data' => null];
        }

        // Remove + from phone number if present
        $to = ltrim($to, '+');

        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$phoneNumberId}/messages";

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'image',
            'image' => [
                'link' => $imageUrl,
            ],
        ];

        if ($caption) {
            $payload['image']['caption'] = $caption;
        }

        try {
            $response = Http::withToken($accessToken)
                ->asJson()
                ->post($endpoint, $payload);

            return $this->handleResponse($response, 'Image');
        } catch (\Exception $e) {
            Log::error('WhatsAppCloudApiService sendImage Exception: '.$e->getMessage());

            return ['success' => false, 'error' => $e->getMessage(), 'data' => null];
        }
    }

    /**
     * Send an audio message via WhatsApp Cloud API.
     */
    public function sendAudio(string $to, string $audioUrl, ?string $accessToken = null, ?string $phoneNumberId = null): array
    {
        $accessToken = $accessToken ?? $this->accessToken;
        $phoneNumberId = $phoneNumberId ?? $this->phoneNumberId;

        if (! $accessToken || ! $phoneNumberId) {
            Log::error('WhatsAppCloudApiService: Service not configured.');

            return ['success' => false, 'error' => 'WhatsApp Cloud API service not configured.', 'data' => null];
        }

        $to = ltrim($to, '+');
        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$phoneNumberId}/messages";

        try {
            $response = Http::withToken($accessToken)
                ->asJson()
                ->post($endpoint, [
                    'messaging_product' => 'whatsapp',
                    'to' => $to,
                    'type' => 'audio',
                    'audio' => [
                        'link' => $audioUrl,
                    ],
                ]);

            return $this->handleResponse($response, 'Audio message');
        } catch (\Exception $e) {
            Log::error('WhatsAppCloudApiService sendAudio Exception: '.$e->getMessage());

            return ['success' => false, 'error' => $e->getMessage(), 'data' => null];
        }
    }

    /**
     * Send a video message via WhatsApp Cloud API.
     */
    public function sendVideo(string $to, string $videoUrl, ?string $caption = null, ?string $accessToken = null, ?string $phoneNumberId = null): array
    {
        $accessToken = $accessToken ?? $this->accessToken;
        $phoneNumberId = $phoneNumberId ?? $this->phoneNumberId;

        if (! $accessToken || ! $phoneNumberId) {
            Log::error('WhatsAppCloudApiService: Service not configured.');

            return ['success' => false, 'error' => 'WhatsApp Cloud API service not configured.', 'data' => null];
        }

        $to = ltrim($to, '+');
        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$phoneNumberId}/messages";

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'video',
            'video' => [
                'link' => $videoUrl,
            ],
        ];

        if ($caption) {
            $payload['video']['caption'] = $caption;
        }

        try {
            $response = Http::withToken($accessToken)
                ->asJson()
                ->post($endpoint, $payload);

            return $this->handleResponse($response, 'Video message');
        } catch (\Exception $e) {
            Log::error('WhatsAppCloudApiService sendVideo Exception: '.$e->getMessage());

            return ['success' => false, 'error' => $e->getMessage(), 'data' => null];
        }
    }

    /**
     * Send a location message via WhatsApp Cloud API.
     */
    public function sendLocation(
        string $to,
        float $latitude,
        float $longitude,
        ?string $name = null,
        ?string $address = null,
        ?string $accessToken = null,
        ?string $phoneNumberId = null
    ): array {
        $accessToken = $accessToken ?? $this->accessToken;
        $phoneNumberId = $phoneNumberId ?? $this->phoneNumberId;

        if (! $accessToken || ! $phoneNumberId) {
            Log::error('WhatsAppCloudApiService: Service not configured.');

            return ['success' => false, 'error' => 'WhatsApp Cloud API service not configured.', 'data' => null];
        }

        $to = ltrim($to, '+');
        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$phoneNumberId}/messages";

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'location',
            'location' => [
                'latitude' => $latitude,
                'longitude' => $longitude,
            ],
        ];

        if ($name) {
            $payload['location']['name'] = $name;
        }

        if ($address) {
            $payload['location']['address'] = $address;
        }

        try {
            $response = Http::withToken($accessToken)
                ->asJson()
                ->post($endpoint, $payload);

            return $this->handleResponse($response, 'Location message');
        } catch (\Exception $e) {
            Log::error('WhatsAppCloudApiService sendLocation Exception: '.$e->getMessage());

            return ['success' => false, 'error' => $e->getMessage(), 'data' => null];
        }
    }

    /**
     * Get templates for a WABA.
     */
    public function getTemplates(?string $wabaId = null, ?string $accessToken = null): array
    {
        $accessToken = $accessToken ?? $this->accessToken;
        $wabaId = $wabaId ?? $this->wabaId;

        if (! $accessToken || ! $wabaId) {
            Log::error('WhatsAppCloudApiService: Access token or WABA ID not configured.');

            return ['success' => false, 'error' => 'WhatsApp Cloud API service not configured. Missing access token or WABA ID.', 'data' => null];
        }

        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$wabaId}/message_templates";

        try {
            $response = Http::withToken($accessToken)
                ->get($endpoint);

            $responseData = $response->json();

            if ($response->successful()) {
                return [
                    'success' => true,
                    'data' => $responseData,
                ];
            }

            return ['success' => false, 'error' => $responseData['error']['message'] ?? 'Failed to get templates.', 'data' => $responseData];
        } catch (\Exception $e) {
            Log::error('WhatsAppCloudApiService getTemplates Exception: '.$e->getMessage());

            return ['success' => false, 'error' => $e->getMessage(), 'data' => null];
        }
    }

    /**
     * Uploads a sample file via Meta's resumable Upload API and returns the
     * file handle required as a message template's header "example" asset
     * (a DOCUMENT/IMAGE/VIDEO header template can't be submitted for review
     * without one). This handle is only used at template-creation time —
     * sending the approved template later uses an ordinary media ID from
     * uploadMedia(), not this handle.
     *
     * @return array{success: bool, handle?: string, error?: string, data?: mixed}
     */
    public function uploadTemplateHeaderExample(
        string $fileContent,
        string $mimeType,
        ?string $appId = null,
        ?string $accessToken = null
    ): array {
        $accessToken = $accessToken ?? $this->accessToken;
        $appId = $appId ?? config('services.whatsapp_cloud.app_id');

        if (! $accessToken || ! $appId) {
            Log::error('WhatsAppCloudApiService: Access token or app ID not configured.');

            return ['success' => false, 'error' => 'WhatsApp Cloud API app ID not configured.'];
        }

        try {
            $sessionResponse = Http::withToken($accessToken)
                ->post("{$this->baseUrl}/{$this->apiVersion}/{$appId}/uploads", [
                    'file_length' => strlen($fileContent),
                    'file_type' => $mimeType,
                ]);

            $sessionId = $sessionResponse->json('id');

            if (! $sessionResponse->successful() || ! $sessionId) {
                return ['success' => false, 'error' => $sessionResponse->json('error.message') ?? 'Failed to start upload session.', 'data' => $sessionResponse->json()];
            }

            $uploadResponse = Http::withHeaders([
                'Authorization' => "OAuth {$accessToken}",
                'file_offset' => '0',
            ])->withBody($fileContent, $mimeType)
                ->post("{$this->baseUrl}/{$this->apiVersion}/{$sessionId}");

            $handle = $uploadResponse->json('h');

            if (! $uploadResponse->successful() || ! $handle) {
                return ['success' => false, 'error' => $uploadResponse->json('error.message') ?? 'Failed to upload template example file.', 'data' => $uploadResponse->json()];
            }

            return ['success' => true, 'handle' => $handle, 'data' => $uploadResponse->json()];
        } catch (\Exception $e) {
            Log::error('WhatsAppCloudApiService uploadTemplateHeaderExample Exception: '.$e->getMessage());

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Creates (submits for review) a WhatsApp message template. Meta reviews
     * and approves/rejects it asynchronously — the template cannot be used
     * to send messages until its status is APPROVED (check via
     * getTemplates()).
     *
     * @param  array  $components  Template components (HEADER/BODY/FOOTER/BUTTONS), Graph API shape
     * @return array{success: bool, data?: mixed, error?: string}
     */
    public function createTemplate(
        string $name,
        string $languageCode,
        array $components,
        string $category = 'UTILITY',
        ?string $wabaId = null,
        ?string $accessToken = null
    ): array {
        $accessToken = $accessToken ?? $this->accessToken;
        $wabaId = $wabaId ?? $this->wabaId;

        if (! $accessToken || ! $wabaId) {
            Log::error('WhatsAppCloudApiService: Access token or WABA ID not configured.');

            return ['success' => false, 'error' => 'WhatsApp Cloud API service not configured.'];
        }

        try {
            $response = Http::withToken($accessToken)
                ->asJson()
                ->post("{$this->baseUrl}/{$this->apiVersion}/{$wabaId}/message_templates", [
                    'name' => $name,
                    'language' => $languageCode,
                    'category' => $category,
                    'components' => $components,
                ]);

            $responseData = $response->json();

            if ($response->successful()) {
                return ['success' => true, 'data' => $responseData];
            }

            $errorMessage = $responseData['error']['error_user_msg'] ?? $responseData['error']['message'] ?? 'Failed to create template.';
            Log::error("WhatsAppCloudApiService: {$errorMessage}", ['response' => $responseData]);

            return ['success' => false, 'error' => $errorMessage, 'data' => $responseData];
        } catch (\Exception $e) {
            Log::error('WhatsAppCloudApiService createTemplate Exception: '.$e->getMessage());

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Get phone numbers for a WABA.
     *
     * @param  string|null  $wabaId  Optional WABA ID (overrides default)
     * @param  string|null  $accessToken  Optional access token (overrides default)
     * @return array{success: bool, data: mixed, error?: string}
     */
    public function getPhoneNumbers(?string $wabaId = null, ?string $accessToken = null): array
    {
        $accessToken = $accessToken ?? $this->accessToken;
        $wabaId = $wabaId ?? $this->wabaId;
        $phoneNumberId = $this->phoneNumberId;

        if (! $accessToken) {
            Log::error('WhatsAppCloudApiService: Access token not configured.');

            return ['success' => false, 'error' => 'WhatsApp Cloud API service not configured. Missing access token.', 'data' => null];
        }

        // If WABA ID is not provided, try to get phone number details using phone number ID
        if (! $wabaId && $phoneNumberId) {
            // Get phone number details directly
            $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$phoneNumberId}";

            try {
                $response = Http::withToken($accessToken)
                    ->get($endpoint, [
                        'fields' => 'id,display_phone_number,verified_name,quality_rating',
                    ]);

                $responseData = $response->json();

                if ($response->successful() && isset($responseData['id'])) {
                    // Return single phone number in the same format as the list endpoint
                    Log::info('WhatsAppCloudApiService: Phone number retrieved successfully using phone number ID.', [
                        'response' => $responseData,
                    ]);

                    return [
                        'success' => true,
                        'data' => [
                            'data' => [$responseData],
                        ],
                    ];
                }

                // If that fails, try to get WABA ID from the phone number response
                if (isset($responseData['account_id'])) {
                    $wabaId = $responseData['account_id'];
                    Log::info('WhatsAppCloudApiService: Retrieved WABA ID from phone number details.', [
                        'waba_id' => $wabaId,
                    ]);
                } else {
                    // If we can't get WABA ID, return the single phone number we got
                    $errorMessage = 'Failed to get phone numbers.';
                    if (isset($responseData['error']['message'])) {
                        $errorMessage .= ' Error: '.$responseData['error']['message'];
                    }
                    Log::error("WhatsAppCloudApiService: {$errorMessage}", [
                        'response' => $responseData,
                    ]);

                    return ['success' => false, 'error' => $errorMessage, 'data' => $responseData];
                }
            } catch (\Exception $e) {
                Log::error('WhatsAppCloudApiService: Could not get phone number details: '.$e->getMessage());

                return ['success' => false, 'error' => 'Could not retrieve phone number details: '.$e->getMessage(), 'data' => null];
            }
        }

        // If still no WABA ID, return error
        if (! $wabaId) {
            Log::error('WhatsAppCloudApiService: WABA ID not configured and could not be retrieved.');

            return ['success' => false, 'error' => 'WhatsApp Cloud API service not configured. Missing WABA ID. Please configure whatsapp_cloud_waba_id in settings or provide it in the request.', 'data' => null];
        }

        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$wabaId}/phone_numbers";

        try {
            $response = Http::withToken($accessToken)
                ->get($endpoint);

            $responseData = $response->json();

            if ($response->successful()) {
                Log::info('WhatsAppCloudApiService: Phone numbers retrieved successfully.', [
                    'response' => $responseData,
                ]);

                return [
                    'success' => true,
                    'data' => $responseData,
                ];
            }

            $errorMessage = 'Failed to get phone numbers.';
            if (isset($responseData['error']['message'])) {
                $errorMessage .= ' Error: '.$responseData['error']['message'];
            } else {
                $errorMessage .= ' HTTP Status: '.$response->status();
            }

            Log::error("WhatsAppCloudApiService: {$errorMessage}", [
                'response' => $responseData,
                'status_code' => $response->status(),
            ]);

            return ['success' => false, 'error' => $errorMessage, 'data' => $responseData];
        } catch (\Exception $e) {
            Log::error('WhatsAppCloudApiService getPhoneNumbers Exception: '.$e->getMessage());

            return ['success' => false, 'error' => $e->getMessage(), 'data' => null];
        }
    }

    /**
     * Handles the response from the WhatsApp Cloud API.
     *
     * @return array{success: bool, data: mixed, error?: string, message_id?: string}
     */
    protected function handleResponse(Response $response, string $actionDescription): array
    {
        $responseData = $response->json();

        if ($response->successful() && isset($responseData['messages']) && ! empty($responseData['messages'])) {
            $messageId = $responseData['messages'][0]['id'] ?? null;

            Log::info("WhatsAppCloudApiService: {$actionDescription} sent successfully.", [
                'response' => $responseData,
                'message_id' => $messageId,
            ]);

            return [
                'success' => true,
                'data' => $responseData,
                'message_id' => $messageId,
            ];
        }

        $errorMessage = "Failed to send {$actionDescription}.";

        if (isset($responseData['error']['message'])) {
            $errorMessage .= ' Error: '.$responseData['error']['message'];
        } elseif (! $response->successful()) {
            $errorMessage .= ' HTTP Status: '.$response->status();
        }

        Log::error("WhatsAppCloudApiService: {$errorMessage}", [
            'response' => $responseData,
            'status_code' => $response->status(),
        ]);

        return ['success' => false, 'error' => $errorMessage, 'data' => $responseData];
    }

    /**
     * Format a phone number to international format for WhatsApp Cloud API.
     * WhatsApp Cloud API expects numbers without + prefix.
     */
    public static function formatPhoneNumber(string $phoneNumber, string $defaultCountryCode = '249'): ?string
    {
        if (empty(trim($phoneNumber))) {
            return null;
        }

        // Remove common characters like +, -, spaces, parentheses
        $cleanedNumber = preg_replace('/[^\d]/', '', $phoneNumber);

        // If it starts with 0, remove it (common for local numbers like 0991961111)
        if (str_starts_with($cleanedNumber, '0')) {
            $cleanedNumber = substr($cleanedNumber, 1);
        }

        // If it doesn't start with the default country code, prepend it
        if (! str_starts_with($cleanedNumber, $defaultCountryCode)) {
            $cleanedNumber = $defaultCountryCode.$cleanedNumber;
        }

        // Basic length check (country code + 8-10 digits)
        if (strlen($cleanedNumber) < 10 || strlen($cleanedNumber) > 15) {
            Log::warning("WhatsAppCloudApiService: Potentially invalid phone number format: {$phoneNumber} -> {$cleanedNumber}");
        }

        // WhatsApp Cloud API expects numbers without + prefix
        return $cleanedNumber;
    }
}
