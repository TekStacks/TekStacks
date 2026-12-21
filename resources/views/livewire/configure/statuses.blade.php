<div>
    <x-heading title="Statuses">
        <p>The states equipment can be in, each with a color. Three have a job: the <strong>available</strong> status is what equipment returns to on check in, <strong>assigned</strong> is set when someone is given it, and <strong>disposed</strong> is final.</p>
        <p>Add your own for everything in between, such as In repair or Lost. Name and color them however you work, and drag to set the order they are offered in.</p>
    </x-heading>
    {{ $this->table }}
</div>
