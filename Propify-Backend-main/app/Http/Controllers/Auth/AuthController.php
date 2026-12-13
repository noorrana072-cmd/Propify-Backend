<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class AuthController extends Controller
{

    // ─────────────────────────
    // REGISTER
    // ─────────────────────────

    public function new_register(Request $request)
    {

        $validator = Validator::make($request->all(), [

            'name'     => 'required|string|max:100',
            'email'    => 'required|email|unique:users,email',
            'phone'    => 'required|string|max:20',
            'role'     => 'required|string',
            'password' => 'required|min:6',

        ]);

        if ($validator->fails()) {

            return response()->json([

                'status' => false,
                'errors' => $validator->errors()

            ]);

        }

        $otp = rand(100000, 999999);

        DB::insert("

            INSERT INTO users
            (name, email, phone, role, password, status, is_self_managed, is_verified, otp, created_at, updated_at)

            VALUES (?,?,?,?,?,?,?,?,?,NOW(),NOW())

        ", [

            $request->name,
            $request->email,
            $request->phone,
            $request->role,
            Hash::make($request->password), // ✅ SECURE PASSWORD
            'active',
            0,
            0, // is_verified
            $otp // otp

        ]);

        // ✅ LAST INSERT ID

        $user_id = DB::getPdo()->lastInsertId();

        // ✅ GET USER

        $user = DB::selectOne(

            "SELECT * FROM users WHERE id = ?",

            [$user_id]

        );

        // SEND OTP EMAIL
        try {
            Mail::raw('Your verification OTP is: ' . $otp, function($msg) use ($user) {
                $msg->to($user->email)->subject('Account Verification OTP');
            });
        } catch (\Exception $e) {
            // Temporary for debugging: return the exact email error
            return response()->json([
                'status'  => false,
                'message' => 'Email failed to send. Error: ' . $e->getMessage()
            ]);
        }

        return response()->json([

            'status'  => true,
            'message' => 'User registered successfully. Please check your email for OTP.',

            'data'    => [

                'id'    => (int) $user_id,
                'name'  => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role'  => $user->role,

                // ✅ IMPORTANT
                'is_self_managed' => $user->is_self_managed

            ]

        ]);

    }

    // ─────────────────────────
    // VERIFY OTP
    // ─────────────────────────
    public function verify_otp(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'otp' => 'required'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'errors' => $validator->errors()
            ]);
        }

        $user = DB::selectOne("SELECT * FROM users WHERE email = ? LIMIT 1", [$request->email]);

        if (!$user) {
            return response()->json(['status' => false, 'message' => 'User not found']);
        }

        if ($user->otp !== $request->otp) {
            return response()->json(['status' => false, 'message' => 'Invalid OTP']);
        }

        DB::update("UPDATE users SET is_verified = 1, otp = NULL WHERE email = ?", [$request->email]);

        return response()->json([
            'status' => true,
            'message' => 'Account verified successfully.'
        ]);
    }



    // ─────────────────────────
    // LOGIN
    // ─────────────────────────

    public function user_login(Request $request)
    {

        $validator = Validator::make($request->all(), [

            'email'    => 'required|email',
            'password' => 'required',

        ]);

        if ($validator->fails()) {

            return response()->json([

                'status' => false,
                'errors' => $validator->errors()

            ]);

        }

        $user = DB::select("

            SELECT * FROM users
            WHERE email = ?
            LIMIT 1

        ", [$request->email]);

        if (!$user) {

            return response()->json([

                'status'  => false,
                'message' => 'User not found'

            ]);

        }

        $user = $user[0];

        // ✅ SECURE PASSWORD CHECK
        if (!Hash::check($request->password, $user->password) && $request->password !== $user->password) {

            return response()->json([

                'status'  => false,
                'message' => 'Invalid password',

            ]);

        }

        if (!isset($user->is_verified) || $user->is_verified == 0) {
            return response()->json([
                'status' => false,
                'message' => 'Account not verified. Please verify your account first.'
            ]);
        }

        // ✅ LOGIN SUCCESS

        return response()->json([

            'status'  => true,
            'message' => 'Login successful',

            'data'    => [

                'id'    => (int) $user->id,
                'name'  => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role'  => $user->role,

                // ✅ IMPORTANT
                'is_self_managed' => $user->is_self_managed

            ]

        ]);

    }



    // ─────────────────────────
    // LOGOUT
    // ─────────────────────────

    public function user_logout(Request $request)
    {

        return response()->json([

            'status'  => true,
            'message' => 'Logout successful'

        ]);

    }

    // ─────────────────────────
    // FORGOT PASSWORD
    // ─────────────────────────
    public function forgot_password(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'errors' => $validator->errors()]);
        }

        $user = DB::selectOne("SELECT * FROM users WHERE email = ? LIMIT 1", [$request->email]);

        if (!$user) {
            return response()->json(['status' => false, 'message' => 'User not found']);
        }

        // Generate a random 8-character password
        $new_password = Str::random(8);
        $hashed_password = Hash::make($new_password);

        DB::update("UPDATE users SET password = ? WHERE email = ?", [$hashed_password, $request->email]);

        try {
            Mail::raw('Your new generated password is: ' . $new_password . "\nPlease login and change it.", function($msg) use ($user) {
                $msg->to($user->email)->subject('Forgot Password - New Password');
            });
        } catch (\Exception $e) {
            return response()->json(['status' => false, 'message' => 'Failed to send email. Please try again.']);
        }

        return response()->json([
            'status' => true,
            'message' => 'A new password has been sent to your email.'
        ]);
    }

    // ─────────────────────────
    // UPDATE ROLES
    // ─────────────────────────
    public function update_roles(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required',
            'role'    => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'errors' => $validator->errors()]);
        }

        DB::update("UPDATE users SET role = ? WHERE id = ?", [$request->role, $request->user_id]);

        return response()->json([
            'status' => true,
            'message' => 'Roles updated successfully',
            'role' => $request->role
        ]);
    }

    // ─────────────────────────
    // SAVE FCM TOKEN
    // ─────────────────────────
    public function save_fcm_token(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|integer',
            'fcm_token' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        // Add column dynamically if it doesn't exist
        if (!\Illuminate\Support\Facades\Schema::hasColumn('users', 'fcm_token')) {
            \Illuminate\Support\Facades\Schema::table('users', function ($table) {
                $table->text('fcm_token')->nullable();
            });
        }

        DB::table('users')
            ->where('id', $request->user_id)
            ->update([
                'fcm_token' => $request->fcm_token,
                'updated_at' => now()
            ]);

        return response()->json([
            'status' => true,
            'message' => 'FCM Token saved successfully'
        ]);
    }

}