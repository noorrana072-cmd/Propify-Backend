<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class OwnerPropertyController extends Controller
{
    public function createProperty(Request $request)
    {
        // ── DEBUG: exact errors return karo ──
        $validator = Validator::make($request->all(), [
            'owner_id'         => 'required',
            'title'            => 'required|string|max:150',
            'description'      => 'required|string',
            'property_type'    => 'required|string',
            'rent_amount'      => 'required|numeric',
            'security_deposit' => 'required|numeric',
            'rooms'            => 'required',
            'bathrooms'        => 'required',
            'area_sqft'        => 'required',
            'city'             => 'required|string',
            'neighborhood'     => 'nullable|string',
            'address'          => 'required|string',
            'latitude'         => 'required',
            'longitude'        => 'required',

            // Flutter images[] bhejta hai — dono accept karo
            'images'           => 'nullable|array',
            'images.*'         => 'nullable|image|mimes:jpg,jpeg,png,webp|max:8192',
            'images[]'         => 'nullable',

            'primary_image_index' => 'nullable',

            // Flutter amenity_id[] bhejta hai — nullable rakho
            'amenity_id'       => 'nullable',
            'amenity_id.*'     => 'nullable',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'errors' => $validator->errors(),
                'received_fields' => array_keys($request->all()), // debug
            ], 422);
        }

        // ── Image check — images ya images[] dono handle karo ──
        $hasImages = $request->hasFile('images') || $request->hasFile('images[]');

        if (!$hasImages) {
            return response()->json([
                'status'  => false,
                'message' => 'Please select at least one image',
            ], 422);
        }

        try {
            DB::beginTransaction();

            // ── INSERT PROPERTY ──
            DB::insert("
                INSERT INTO properties
                (owner_id, title, description, property_type, rent_amount, security_deposit,
                rooms, bathrooms, area_sqft, city, neighborhood, address, latitude, longitude, status, created_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())
            ", [
                $request->owner_id,
                $request->title,
                $request->description,
                $request->property_type,
                $request->rent_amount,
                $request->security_deposit,
                $request->rooms,
                $request->bathrooms,
                $request->area_sqft,
                $request->city,
                $request->neighborhood ?? null,
                $request->address,
                $request->latitude,
                $request->longitude,
                'available',
            ]);

            $property_id = DB::getPdo()->lastInsertId();

            // ── IMAGE UPLOAD — images[] aur images dono handle ──
            $images = $request->file('images') ?? $request->file('images[]') ?? [];

            if (!is_array($images)) {
                $images = [$images];
            }

            $primaryIndex = $request->primary_image_index ?? 0;

            $uploadPath = public_path('uploads/properties');
            if (!file_exists($uploadPath)) {
                @mkdir($uploadPath, 0777, true);
            }

            foreach ($images as $index => $file) {
                if (!$file) continue;

                $filename  = time() . '_' . $index . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $file->getClientOriginalName());
                $file->move($uploadPath, $filename);
                $imagePath = 'uploads/properties/' . $filename;
                $isPrimary = ($index == $primaryIndex) ? 1 : 0;

                DB::insert("
                    INSERT INTO property_images
                    (property_id, image_url, is_primary, created_at)
                    VALUES (?,?,?,NOW())
                ", [$property_id, $imagePath, $isPrimary]);
            }

            // ── AMENITIES — amenity_id[] aur amenity_id dono handle ──
            // Flutter amenity_id[] bhejta hai
            $amenities = $request->input('amenity_id');

            if (empty($amenities)) {
                // Try amenity_id[] key se
                $amenities = $request->input('amenity_id[]');
            }

            // All posted fields se bhi check karo
            $allInput = $request->all();
            if (empty($amenities) && isset($allInput['amenity_id'])) {
                $amenities = $allInput['amenity_id'];
            }

            if (is_string($amenities)) {
                $amenities = json_decode($amenities, true);
            }

            if (is_array($amenities)) {
                foreach ($amenities as $amenity_id) {
                    if (!$amenity_id) continue;
                    DB::insert("
                        INSERT INTO property_amenities (property_id, amenity_id)
                        VALUES (?,?)
                    ", [$property_id, $amenity_id]);
                }
            }

            DB::commit();

            return response()->json([
                'status'      => true,
                'message'     => 'Property created successfully',
                'property_id' => $property_id,
            ]);

        } catch (\Exception $e) {
            DB::rollback();
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage() ?: 'Something went wrong',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    // ── UPDATE PROPERTY ──
    public function updateProperty(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'property_id'      => 'required|integer|exists:properties,id',
            'title'            => 'required|string|max:150',
            'description'      => 'required|string',
            'property_type'    => 'required',
            'rent_amount'      => 'required|numeric',
            'security_deposit' => 'required|numeric',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'errors' => $validator->errors(),
            ]);
        }

        try {
            DB::update("
                UPDATE properties SET
                title = ?, description = ?, property_type = ?,
                rent_amount = ?, security_deposit = ?
                WHERE id = ?
            ", [
                $request->title,
                $request->description,
                $request->property_type,
                $request->rent_amount,
                $request->security_deposit,
                $request->property_id,
            ]);

            return response()->json([
                'status'  => true,
                'message' => 'Property updated successfully',
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Error updating property',
                'error'   => $e->getMessage(),
            ]);
        }
    }

    // ── UNLIST PROPERTY ──
    public function unlistProperty(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'property_id' => 'required|integer|exists:properties,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'errors' => $validator->errors(),
            ]);
        }

        try {
            DB::update("
                UPDATE properties SET status = 'unlisted' WHERE id = ?
            ", [$request->property_id]);

            return response()->json([
                'status'  => true,
                'message' => 'Property unlisted successfully',
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Error updating property status',
                'error'   => $e->getMessage(),
            ]);
        }
    }
}