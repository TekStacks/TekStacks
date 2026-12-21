<div>
    <x-heading title="Clusters">
        <p>This client's clusters of hypervisor hosts: vSphere, Nutanix AHV, Proxmox VE, Hyper-V or XCP-ng. A cluster's hosts are servers (or hyperconverged storage) with a hypervisor set, and its virtual machines move between them. A single host on its own needs no cluster.</p>
    </x-heading>
    {{ $this->table }}
</div>
