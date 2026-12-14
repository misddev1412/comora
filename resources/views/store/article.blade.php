@extends('store.subpage')

@section('subpage')
<x-store.breadcrumbs :links="['Tin tức' => route('articles.index')]" :current="$article->title" />
@include('store.article-content')
<a class="sub-link" href="{{ route('articles.index') }}">← Tất cả bài viết</a>
@endsection
