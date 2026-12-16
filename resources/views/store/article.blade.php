@extends('store.subpage')

@include('store.detail-styles')

@section('subpage')
    <x-store.breadcrumbs :links="['Tin tức' => route('articles.index')]" :current="$article->title" />
    @include('store.article-content', ['showArticleNavigation' => true])
@endsection
