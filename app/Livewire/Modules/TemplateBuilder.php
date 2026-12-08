<?php

namespace App\Livewire\Modules;

use App\Models\WabaAccount;
use App\Models\WhatsAppTemplate;
use App\Services\AuditLogger;
use App\Services\TenantContext;
use App\Services\WhatsApp\MediaCacheService;
use App\Services\WhatsApp\WhatsAppManager;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

#[Layout('layouts.app')]
#[Title('Template Builder — PulseWA')]
class TemplateBuilder extends Component
{
    use WithFileUploads;

    public ?int $wabaAccountId = null;

    public string $name = '';

    public string $language = 'en_US';

    public string $category = 'UTILITY';

    public string $headerType = 'NONE'; // NONE, TEXT, IMAGE, VIDEO, DOCUMENT

    public string $headerText = '';

    public $headerFile = null;

    public string $headerHandle = '';

    public string $bodyText = 'Hello {{1}}, your order {{2}} is confirmed.';

    /**
     * @var array<int, string>
     */
    public array $bodySamples = [1 => 'Alex', 2 => '#1042'];

    public string $footerText = '';

    /**
     * @var array<int, array<string, string>>
     */
    public array $buttons = [];

    // Carousel (up to 10 cards), Limited-Time Offer, and Authentication OTP
    /**
     * @var array<int, array<string, string>>
     */
    public array $carouselCards = [];

    public bool $ltoEnabled = false;

    public string $ltoText = 'Limited time offer!';

    public bool $ltoHasExpiration = true;

    public string $otpType = 'NONE'; // NONE, ONE_TAP, ZERO_TAP, COPY_CODE

    public function addCarouselCard(): void
    {
        if (count($this->carouselCards) >= 10) {
            return;
        }

        $this->carouselCards[] = [
            'body' => 'Card ' . (count($this->carouselCards) + 1) . ' details',
            'header_handle' => '',
            'button_text' => 'View Item',
        ];
    }

    public function mount(TenantContext $tenantContext): void
    {
        $tenant = $tenantContext->getTenant();
        $first = $tenant ? WabaAccount::forTenant($tenant)->where('is_active', true)->first() : null;
        $this->wabaAccountId = $first?->id;
    }

    public function addButton(string $type = 'QUICK_REPLY'): void
    {
        if (count($this->buttons) >= 10) {
            return;
        }

        $this->buttons[] = [
            'type' => $type,
            'text' => match ($type) {
                'QUICK_REPLY' => 'Yes, please',
                'URL' => 'Visit Website',
                'PHONE_NUMBER' => 'Call Support',
                'COPY_CODE' => 'Copy Offer Code',
                'FLOW' => 'Open Form',
                default => 'Action',
            },
            'url' => '',
            'phone_number' => '',
            'example' => '',
            'flow_id' => '',
        ];
    }

    public function removeButton(int $index): void
    {
        unset($this->buttons[$index]);
        $this->buttons = array_values($this->buttons);
    }

    /**
     * @return array<int, int>
     */
    public function detectedVariables(): array
    {
        preg_match_all('/\{\{(\d+)\}\}/', $this->bodyText, $matches);
        $nums = array_map('intval', $matches[1] ?? []);
        $nums = array_values(array_unique($nums));
        sort($nums);

        return $nums;
    }

    public function renderedBodyPreview(): string
    {
        $preview = $this->bodyText;
        foreach ($this->detectedVariables() as $varNum) {
            $sample = $this->bodySamples[$varNum] ?? "{{{$varNum}}}";
            $preview = str_replace("{{{$varNum}}}", $sample !== '' ? $sample : "{{{$varNum}}}", $preview);
        }

        return $preview;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function buildComponentsPayload(?WabaAccount $account = null, ?MediaCacheService $mediaCache = null): array
    {
        $components = [];

        if ($this->headerType === 'TEXT' && $this->headerText !== '') {
            $components[] = [
                'type' => 'HEADER',
                'format' => 'TEXT',
                'text' => $this->headerText,
            ];
        } elseif (in_array($this->headerType, ['IMAGE', 'VIDEO', 'DOCUMENT'], true)) {
            $handle = $this->headerHandle;

            if ($this->headerFile && $account && $mediaCache) {
                $contents = file_get_contents($this->headerFile->getRealPath());
                $mime = $this->headerFile->getMimeType() ?: 'application/octet-stream';
                $cached = $mediaCache->getOrUploadHeaderHandle(
                    $account,
                    $contents,
                    $mime,
                    $this->headerFile->getClientOriginalName()
                );
                $handle = (string) $cached->header_handle;
            }

            $headerComp = [
                'type' => 'HEADER',
                'format' => $this->headerType,
            ];

            if ($handle !== '') {
                $headerComp['example'] = ['header_handle' => [$handle]];
            }

            $components[] = $headerComp;
        }

        $bodyComp = [
            'type' => 'BODY',
            'text' => $this->bodyText,
        ];

        $vars = $this->detectedVariables();
        if ($vars !== []) {
            $samples = [];
            foreach ($vars as $v) {
                $samples[] = (string) ($this->bodySamples[$v] ?? 'Sample');
            }
            $bodyComp['example'] = ['body_text' => [$samples]];
        }
        $components[] = $bodyComp;

        if ($this->footerText !== '') {
            $components[] = [
                'type' => 'FOOTER',
                'text' => $this->footerText,
            ];
        }

        if ($this->buttons !== []) {
            $mappedButtons = [];
            foreach ($this->buttons as $btn) {
                $type = $btn['type'] ?? 'QUICK_REPLY';
                $entry = ['type' => $type, 'text' => $btn['text'] ?? ''];

                if ($type === 'URL') {
                    $entry['url'] = $btn['url'] ?? '';
                } elseif ($type === 'PHONE_NUMBER') {
                    $entry['phone_number'] = $btn['phone_number'] ?? '';
                } elseif ($type === 'COPY_CODE') {
                    unset($entry['text']);
                    $entry['example'] = $btn['example'] ?? 'SAVE20';
                } elseif ($type === 'FLOW') {
                    $entry['flow_id'] = $btn['flow_id'] ?? '';
                }

                $mappedButtons[] = $entry;
            }

            $components[] = [
                'type' => 'BUTTONS',
                'buttons' => $mappedButtons,
            ];
        }

        if ($this->ltoEnabled) {
            $components[] = [
                'type' => 'LIMITED_TIME_OFFER',
                'limited_time_offer' => [
                    'text' => $this->ltoText,
                    'has_expiration' => $this->ltoHasExpiration,
                ],
            ];
        }

        if ($this->carouselCards !== []) {
            $cards = [];
            foreach (array_slice($this->carouselCards, 0, 10) as $card) {
                $cards[] = [
                    'components' => [
                        [
                            'type' => 'HEADER',
                            'format' => 'IMAGE',
                            'example' => ['header_handle' => [$card['header_handle'] ?: '4::sample']],
                        ],
                        [
                            'type' => 'BODY',
                            'text' => $card['body'] ?? '',
                        ],
                        [
                            'type' => 'BUTTONS',
                            'buttons' => [['type' => 'QUICK_REPLY', 'text' => $card['button_text'] ?? 'View']],
                        ],
                    ],
                ];
            }
            $components[] = [
                'type' => 'CAROUSEL',
                'cards' => $cards,
            ];
        }

        if ($this->category === 'AUTHENTICATION' && $this->otpType !== 'NONE') {
            $components[] = [
                'type' => 'BUTTONS',
                'buttons' => [[
                    'type' => 'OTP',
                    'otp_type' => $this->otpType,
                    'text' => 'Verify Code',
                ]],
            ];
        }

        return $components;
    }

    public function submitTemplate(
        TenantContext $tenantContext,
        WhatsAppManager $whatsAppManager,
        MediaCacheService $mediaCache,
        AuditLogger $auditLogger,
    ): void {
        $this->validate([
            'wabaAccountId' => ['required', 'integer'],
            'name' => ['required', 'string', 'regex:/^[a-z0-9_]+$/', 'max:128'],
            'language' => ['required', 'string', 'max:24'],
            'category' => ['required', 'in:UTILITY,MARKETING,AUTHENTICATION'],
            'bodyText' => ['required', 'string', 'max:1024'],
            'footerText' => ['nullable', 'string', 'max:60'],
        ]);

        $tenant = $tenantContext->getTenant();
        $account = WabaAccount::forTenant($tenant)->findOrFail($this->wabaAccountId);

        try {
            $components = $this->buildComponentsPayload($account, $mediaCache);

            $payload = [
                'name' => $this->name,
                'language' => $this->language,
                'category' => $this->category,
                'components' => $components,
            ];

            $response = $whatsAppManager->driver($account)->createMessageTemplate($payload);

            $template = WhatsAppTemplate::updateOrCreate(
                [
                    'waba_account_id' => $account->id,
                    'name' => $this->name,
                    'language' => $this->language,
                ],
                [
                    'tenant_id' => $tenant->id,
                    'meta_template_id' => isset($response['id']) ? (string) $response['id'] : null,
                    'category' => $this->category,
                    'components_json' => $components,
                    'status' => strtoupper((string) ($response['status'] ?? 'PENDING')),
                ]
            );

            $auditLogger->log(
                action: 'template.submitted',
                auditable: $template,
                newValues: ['name' => $template->name, 'status' => $template->status],
                tenantId: $tenant->id,
                userId: auth()->id(),
            );

            $this->dispatch('toast', [
                'title' => 'Template submitted to Meta',
                'message' => "{$template->name} ({$template->status})",
                'type' => 'success',
            ]);
        } catch (Throwable $e) {
            $this->dispatch('toast', [
                'title' => 'Template submission failed',
                'message' => $e->getMessage(),
                'type' => 'error',
            ]);
        }
    }

    public function render(TenantContext $tenantContext)
    {
        $tenant = $tenantContext->getTenant();

        return view('livewire.modules.template-builder', [
            'accounts' => WabaAccount::forTenant($tenant)->where('is_active', true)->get(),
            'templates' => WhatsAppTemplate::forTenant($tenant)->latest('id')->get(),
            'variables' => $this->detectedVariables(),
            'previewBody' => $this->renderedBodyPreview(),
        ])->layoutData(['header' => 'Message Templates']);
    }
}
