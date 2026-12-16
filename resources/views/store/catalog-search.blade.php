<form class="category-detail-search" action="{{ $catalogUrl }}" method="get" role="search" aria-label="{{ $searchLabel }}">
    <input name="q" type="search" maxlength="100" value="{{ $term }}" aria-label="{{ $searchLabel }}"
        placeholder="Tên, mã hoặc model xe">
    <button class="sub-button" type="submit">Tìm kiếm</button>
</form>
