<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class SettingsController extends Controller
{
    private const KEYS = [
        'site.title' => ['string', 'Название сайта'],
        'site.footer' => ['string', 'Текст в подвале'],
        'catalog.perPage' => ['integer', 'Карточек каталога на странице'],
        'analytics.retentionDays' => ['integer', 'Хранить аналитику, дней'],
        'editor.autosaveSeconds' => ['integer', 'Интервал автосохранения, сек'],
        'public.showQrCard' => ['boolean', 'Показывать QR-карточку на странице'],
    ];

    public function __construct(private AuditService $audit) {}

    public function index(): View
    {
        $settings = [];
        foreach (self::KEYS as $key => [$type, $label]) {
            $setting = SystemSetting::query()->find($key);
            $settings[$key] = [
                'label' => $label,
                'type' => $type,
                'value' => $setting?->value ?? $this->defaultValue($key),
                'description' => $setting?->description,
            ];
        }

        return view('admin.settings.index', ['settings' => $settings]);
    }

    public function update(Request $request): RedirectResponse
    {
        foreach (self::KEYS as $key => [$type, $label]) {
            if (! $request->has($key)) {
                continue;
            }

            $value = $type === 'boolean' ? $request->boolean($key) : $request->input($key);
            if ($type === 'integer') {
                $value = max(0, min(3650, (int) $value));
            }

            SystemSetting::query()->updateOrCreate(['key' => $key], [
                'value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value,
                'type' => $type,
                'description' => $label,
            ]);
        }

        $this->audit->log('settings.updated', SystemSetting::class, null, 'Обновлены системные настройки');

        return back()->with('status', 'Настройки сохранены.');
    }

    private function defaultValue(string $key): string
    {
        return match ($key) {
            'site.title' => 'Книга памяти: Символы Победы',
            'site.footer' => '© '.now()->year.' Южный университет (ИУБиП) · Книга памяти: Символы Победы',
            'catalog.perPage' => '12',
            'analytics.retentionDays' => '365',
            'editor.autosaveSeconds' => '8',
            'public.showQrCard' => '1',
            default => '',
        };
    }
}
