<x-filament-panels::page>
    @php
        $details = $this->data['footer_details'];
        $map = \App\Storefront\FooterContact::withMapUrls($details);
    @endphp

    <div class="contact-preview">
        @foreach (['header' => ['Đầu trang', 'Sửa số đầu trang', 'headerPhones'], 'phones' => ['Nội dung', 'Sửa số nội dung', 'bodyPhones']] as $location => [$label, $button, $action])
            <section class="contact-preview-section" aria-labelledby="contacts-{{ $location }}">
                <div class="contact-preview-heading">
                    <h2 id="contacts-{{ $location }}">{{ $label }}</h2>
                    <x-admin.action-icon-button :icon="\App\Filament\ActionIcons::EDIT" :label="$button" wire:click="mountAction('{{ $action }}')" />
                </div>
                @include('filament.pages.storefront-contact-phones', ['phones' => $this->data[$location]])
            </section>
        @endforeach

        <section class="contact-preview-section" aria-labelledby="contacts-footer">
            <div class="contact-preview-heading">
                <h2 id="contacts-footer">Chân trang</h2>
            </div>
            <div class="contact-footer-preview">
                <div>
                    <div class="contact-preview-heading">
                        <h3>Thông tin liên hệ</h3>
                        <x-admin.action-icon-button :icon="\App\Filament\ActionIcons::EDIT" label="Sửa thông tin" wire:click="mountAction('footerDetails')" />
                    </div>
                    <dl class="contact-preview-details">
                        @foreach (['company_name' => 'Tên công ty', 'tax_code' => 'Mã số thuế', 'address' => 'Địa chỉ đăng ký', 'office_address' => 'Văn phòng giao dịch', 'email' => 'Email'] as $key => $label)
                            @if (filled($details[$key]))
                                <div><dt>{{ $label }}</dt><dd>{{ $details[$key] }}</dd></div>
                            @endif
                        @endforeach
                    </dl>
                    @if (! collect(\Illuminate\Support\Arr::except($details, ['show_map', 'map_url', 'map_embed_url']))->contains(fn ($value) => filled($value)))
                        <p class="contact-preview-muted">Chưa có thông tin liên hệ.</p>
                    @endif

                    <div class="contact-preview-heading contact-footer-phones">
                        <h3>Số điện thoại</h3>
                        <x-admin.action-icon-button :icon="\App\Filament\ActionIcons::EDIT" label="Sửa số chân trang" wire:click="mountAction('footerPhones')" />
                    </div>
                    @include('filament.pages.storefront-contact-phones', ['phones' => $this->data['footer']])
                </div>
                <div>
                    <div class="contact-preview-heading">
                        <h3>Google Maps</h3>
                        <x-admin.action-icon-button :icon="\App\Filament\ActionIcons::EDIT" label="Sửa bản đồ" wire:click="mountAction('footerMap')" />
                    </div>
                    @include('filament.pages.storefront-contact-map', ['map' => $map])
                </div>
            </div>
        </section>
    </div>
</x-filament-panels::page>
