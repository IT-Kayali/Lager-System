<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.premium', ['title' => 'Darstellung'])]
#[Title('Darstellung')]
class extends Component {
    //
}; ?>

<div class="stack one">
    @php($design = auth()->user()->designTheme())
    <x-section title="Darstellung">
        <div class="row wr">
            <span class="g">Design<small>Gilt nur für dein Konto, Standard ist Dunkel</small></span>
            <div class="seg" role="group" aria-label="Design" wire:ignore>
                <button type="button" data-theme-set="dark" aria-pressed="{{ $design === 'dark' ? 'true' : 'false' }}">Dunkel</button>
                <button type="button" data-theme-set="light" aria-pressed="{{ $design === 'light' ? 'true' : 'false' }}">Hell</button>
            </div>
        </div>
    </x-section>
</div>
