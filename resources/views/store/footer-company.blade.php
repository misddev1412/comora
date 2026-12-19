@if (filled($storeFooter['company_name']))
    <p><strong>{{ $storeFooter['company_name'] }}</strong></p>
@endif
@if (filled($storeFooter['tax_code']))
    <p class="infoLine" data-i="document"><strong class="footerKey">Mã số thuế:</strong> {{ $storeFooter['tax_code'] }}</p>
@endif
@if (filled($storeFooter['address']))
    <p class="infoLine" data-i="pin"><strong class="footerKey">Địa chỉ:</strong> {{ $storeFooter['address'] }}</p>
@endif
@if (filled($storeFooter['email']))
    <p class="infoLine" data-i="mail"><strong class="footerKey">Email:</strong> <a href="mailto:{{ $storeFooter['email'] }}">{{ $storeFooter['email'] }}</a></p>
@endif
