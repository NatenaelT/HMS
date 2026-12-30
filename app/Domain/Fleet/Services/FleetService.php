<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Services;

use App\Domain\Access\Audit;
use App\Domain\Fleet\Exceptions\FleetException;
use App\Domain\Fleet\Models\FleetVehicle;
use App\Domain\Fleet\Models\TransportTrip;
use Illuminate\Support\Carbon;

/**
 * Transportation & fleet domain service. Runs inside the active tenant context;
 * every mutation is audited. A trip cannot exceed its vehicle's capacity or use
 * a vehicle that is out of service.
 */
class FleetService
{
    /** @param array<string, mixed> $data */
    public function addVehicle(array $data): FleetVehicle
    {
        $capacity = (int) ($data['capacity'] ?? 0);
        if ($capacity <= 0) {
            throw new FleetException('Capacity must be positive.');
        }
        $type = $data['type'] ?? 'sedan';
        if (! in_array($type, FleetVehicle::TYPES, true)) {
            throw new FleetException('Unknown vehicle type.');
        }

        $vehicle = FleetVehicle::create([
            'name' => $data['name'],
            'plate' => $data['plate'] ?? null,
            'type' => $type,
            'capacity' => $capacity,
            'status' => $data['status'] ?? 'available',
        ]);

        Audit::record('fleet.vehicle.added', $vehicle->tenant_id, 'fleet_vehicle', (string) $vehicle->id, null, [
            'name' => $vehicle->name, 'capacity' => $capacity,
        ]);

        return $vehicle;
    }

    /** @param array<string, mixed> $data */
    public function bookTrip(FleetVehicle $vehicle, array $data): TransportTrip
    {
        if ($vehicle->status !== 'available') {
            throw new FleetException("Vehicle {$vehicle->name} is {$vehicle->status} and cannot be booked.");
        }
        $passengers = (int) ($data['passengers'] ?? 1);
        if ($passengers <= 0) {
            throw new FleetException('A trip needs at least one passenger.');
        }
        if ($passengers > $vehicle->capacity) {
            throw new FleetException("{$passengers} passengers exceed the vehicle capacity of {$vehicle->capacity}.");
        }

        $trip = $vehicle->trips()->create([
            'guest_name' => $data['guest_name'],
            'pickup' => $data['pickup'],
            'dropoff' => $data['dropoff'],
            'scheduled_for' => Carbon::parse($data['scheduled_for']),
            'passengers' => $passengers,
            'notes' => $data['notes'] ?? null,
        ]);

        Audit::record('fleet.trip.booked', $trip->tenant_id, 'transport_trip', (string) $trip->id, null, [
            'vehicle' => $vehicle->name, 'scheduled_for' => $trip->scheduled_for->toDateTimeString(),
        ]);

        return $trip;
    }

    public function transition(TransportTrip $trip, string $status): TransportTrip
    {
        if (! $trip->canTransitionTo($status)) {
            throw new FleetException("Cannot move a {$trip->status} trip to {$status}.");
        }
        $trip->update(['status' => $status]);
        Audit::record('fleet.trip.'.$status, $trip->tenant_id, 'transport_trip', (string) $trip->id, null, []);

        return $trip;
    }

    public function setVehicleStatus(FleetVehicle $vehicle, string $status): FleetVehicle
    {
        if (! in_array($status, FleetVehicle::STATUSES, true)) {
            throw new FleetException('Unknown vehicle status.');
        }
        $vehicle->update(['status' => $status]);
        Audit::record('fleet.vehicle.status', $vehicle->tenant_id, 'fleet_vehicle', (string) $vehicle->id, null, ['status' => $status]);

        return $vehicle;
    }
}
