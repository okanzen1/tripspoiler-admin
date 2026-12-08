{{-- "Bunu kullan" düğmelerinin gönderdiği form (sayfanın ana formunun DIŞINDA durmalı) --}}
<form id="image-history-form" method="POST" action="{{ route('image-history.apply') }}" class="hidden">
    @csrf
</form>
