<?php

namespace App\Network;

use App\Models\Circuit;
use App\Models\Location;
use App\Models\PrivateNetwork;
use Illuminate\Support\Collection;

/**
 * What a location connects to through its circuits, the private networks it is on, and how it goes online when that is
 * through another location.
 */
final class LocationConnections
{
    /**
     * The location's circuits by where they go, with the other locations on each private network, the locations it goes
     * online through and those that go online through it. A disconnected circuit counts for none of these but its own
     * list.
     *
     * @param  Collection<int, Circuit>  $circuits  the circuits with an end at the location
     * @return array{connected: list<array{location: Location, circuits: list<Circuit>}>, networks: list<array{network: PrivateNetwork, circuits: list<Circuit>, others: list<array{location: Location, planned: bool}>}>, internet: list<Circuit>, open: list<Circuit>, disconnected: list<Circuit>, through: list<array{location: Location, planned: bool}>, serves: list<array{location: Location, planned: bool}>}
     */
    public function for(Location $location, Collection $circuits): array
    {
        $connected = [];
        $networks = [];
        $internet = [];
        $open = [];
        $disconnected = [];
        foreach ($circuits as $circuit) {
            if ($circuit->status === 'disconnected') {
                $disconnected[] = $circuit;
            } elseif (in_array($circuit->kind, Circuit::TO_PROVIDER, true)) {
                $internet[] = $circuit;
            } elseif ($far = $circuit->farLocation($location)) {
                $connected[$far->public_id] ??= ['location' => $far, 'circuits' => []];
                $connected[$far->public_id]['circuits'][] = $circuit;
            } elseif ($network = $circuit->privateNetwork) {
                $networks[$network->public_id] ??= ['network' => $network, 'circuits' => [], 'others' => $this->others($location, $network)];
                $networks[$network->public_id]['circuits'][] = $circuit;
            } else {
                $open[] = $circuit;
            }
        }
        usort($connected, fn (array $x, array $y) => strnatcasecmp($x['location']->name, $y['location']->name));
        usort($networks, fn (array $x, array $y) => strnatcasecmp($x['network']->name, $y['network']->name));

        return ['connected' => $connected, 'networks' => $networks, 'internet' => $internet, 'open' => $open, 'disconnected' => $disconnected,
            'through' => $this->through($location, $circuits), 'serves' => $this->serves($circuits)];
    }

    /**
     * The other locations with a circuit into the private network.
     *
     * @return list<array{location: Location, planned: bool}>
     */
    private function others(Location $location, PrivateNetwork $network): array
    {
        return self::linked($network->circuits->map(fn (Circuit $circuit) => [[$circuit], $circuit->endLocations()->reject(fn (Location $end) => $end->is($location))])->all());
    }

    /**
     * The other locations whose circuits this one's circuits reach the internet through.
     *
     * @param  Collection<int, Circuit>  $circuits
     * @return list<array{location: Location, planned: bool}>
     */
    private function through(Location $location, Collection $circuits): array
    {
        $links = [];
        foreach ($circuits as $circuit) {
            if ($circuit->upstream && ! $circuit->upstream->endsAt($location)) {
                $links[] = [[$circuit, $circuit->upstream], $circuit->upstream->endLocations()];
            }
        }

        return self::linked($links);
    }

    /**
     * The other locations whose circuits reach the internet through this one's circuits.
     *
     * @param  Collection<int, Circuit>  $circuits
     * @return list<array{location: Location, planned: bool}>
     */
    private function serves(Collection $circuits): array
    {
        $links = [];
        foreach ($circuits as $upstream) {
            foreach ($upstream->downstream as $circuit) {
                $links[] = [[$circuit, $upstream], $circuit->endLocations()->reject(fn (Location $end) => $upstream->endsAt($end))];
            }
        }

        return self::linked($links);
    }

    /**
     * Each location once, by name, leaving out links with a disconnected circuit. It is planned while every link to it
     * has a planned circuit.
     *
     * @param  list<array{0: list<Circuit>, 1: Collection<int, Location>}>  $links  the circuits a link takes, and the
     *                                                                              locations to list for it
     * @return list<array{location: Location, planned: bool}>
     */
    private static function linked(array $links): array
    {
        $linked = [];
        foreach ($links as [$circuits, $locations]) {
            $statuses = array_column($circuits, 'status');
            if (in_array('disconnected', $statuses, true)) {
                continue;
            }
            foreach ($locations as $location) {
                $linked[$location->public_id] ??= ['location' => $location, 'planned' => true];
                $linked[$location->public_id]['planned'] = $linked[$location->public_id]['planned'] && in_array('planned', $statuses, true);
            }
        }
        usort($linked, fn (array $x, array $y) => strnatcasecmp($x['location']->name, $y['location']->name));

        return $linked;
    }
}
