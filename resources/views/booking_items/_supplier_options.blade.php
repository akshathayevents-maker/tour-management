{{-- Suppliers grouped by how well they fit the trip. Expects $item, $destination and the three groups. --}}
                        @if ($matchingSuppliers->isNotEmpty())
                            <optgroup label="Matches {{ $destination }}">
                                @foreach ($matchingSuppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected((int) ($selected ?? $item->supplier_id) === $supplier->id)>{{ $supplier->name }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                        @if ($otherSuppliers->isNotEmpty())
                            <optgroup label="Other locations">
                                @foreach ($otherSuppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected((int) ($selected ?? $item->supplier_id) === $supplier->id)>{{ $supplier->name }} &middot; {{ $supplier->operating_location }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                        @if ($unspecifiedSuppliers->isNotEmpty())
                            <optgroup label="Location not specified">
                                @foreach ($unspecifiedSuppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected((int) ($selected ?? $item->supplier_id) === $supplier->id)>{{ $supplier->name }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                        @if ($matchingSuppliers->isEmpty() && $otherSuppliers->isEmpty() && $unspecifiedSuppliers->isEmpty())
                            <option value="" disabled>No active suppliers yet</option>
                        @endif
