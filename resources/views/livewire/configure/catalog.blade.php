<div>
    <x-heading :title="$kind === 'types' ? 'Types' : 'Makes'">
        @if ($kind === 'types')
            <p>The kinds of equipment you track. Built in types bring their own fields (a laptop has a processor and memory) and suggested lifetimes; add your own for anything else, such as Projector or Badge printer.</p>
        @else
            <p>The companies that make your equipment. Built in makes know their own identifiers, such as Dell's service tag; add your own for anything else.</p>
        @endif
        <p>Hide a built in one you never use, archive one of yours you no longer want offered, and merge a duplicate or a typo into the right one.</p>
    </x-heading>
    {{ $this->table }}
</div>
