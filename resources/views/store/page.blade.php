@extends('store.layout')
@section('title', $page->label().' — '.$store->title())
@section('description', \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $page->text()), 155))

@section('content')
    {{-- صفحة يكتبها التاجر (TAS-2785): نص بفقرات كما كُتب، بلا HTML --}}
    <article class="mx-auto max-w-3xl" data-store-page="{{ $page->slug }}">
        <h1 class="mb-5 text-2xl font-bold">{{ $page->label() }}</h1>
        <div class="card whitespace-pre-line leading-8 text-slate-700 dark:text-slate-200">{{ $page->text() }}</div>
    </article>
@endsection
