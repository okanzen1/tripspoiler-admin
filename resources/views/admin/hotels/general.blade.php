@extends('layouts.admin')

@section('title', __('Genel otel resimleri') . ' · ' . __('Oteller'))

@section('header')
    <x-admin.page-header :title="__('Genel otel resimleri')" :breadcrumb="['Oteller' => route('hotels.index')]" :description="__('Resmi olmayan şehirlerin kartlarında bunlar görünür. Şehre kendi resmini ekleyince onunki görünür.')">
        <x-slot:icon><path d="M3 19V6M3 16h18v3M21 16v-3a3 3 0 0 0-3-3h-7v6" /><circle cx="7" cy="11.5" r="2" /></x-slot:icon>
    </x-admin.page-header>
@endsection

@section('content')
    <x-admin.card class="overflow-hidden">
        <div class="relative overflow-x-auto">
            <table class="w-full text-left text-sm">
                <tbody class="divide-y divide-slate-100">
                    @include('admin.hotels._cards')
                </tbody>
            </table>
        </div>
    </x-admin.card>
@endsection
