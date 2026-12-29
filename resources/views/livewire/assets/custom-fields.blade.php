<div>
    <x-heading title="Custom fields">
        <p>Extra details your company records that TekStacks does not have a field for: on equipment, such as a cost center or a lease end date; on vendors, such as a contract end; or on locations, such as a store number or a region.</p>
        <p>An equipment field can apply to every type or only the types you pick, and shows on the equipment form, its page, and as a column you can turn on in the list. Vendor and location fields show on their forms and pages. A field can be required. Archiving a field hides it but keeps the values already entered.</p>
    </x-heading>
    {{ $this->table }}
</div>
