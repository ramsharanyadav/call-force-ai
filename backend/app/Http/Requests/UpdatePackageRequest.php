<?php
namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;
class UpdatePackageRequest extends FormRequest
{
 public function authorize():bool {return true;}
 public function rules():array
 {
  return ['name'=>['sometimes','required','string','min:2','max:255'],'description'=>['sometimes','nullable','string','max:5000'],
   'price_paise'=>['sometimes','required','integer','min:1'],'credit_paise'=>['sometimes','required','integer','min:1'],
   'validity_days'=>['sometimes','nullable','integer','min:1','max:3650'],'is_active'=>['sometimes','boolean']];
 }
}
