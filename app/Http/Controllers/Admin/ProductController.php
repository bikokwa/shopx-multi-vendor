<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductStoreRequest;
use App\Http\Requests\Admin\ProductUpdateRequest;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Store;
use App\Models\Tag;
use App\Services\AlertService;
use App\Traits\FileUploadTrait;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    use FileUploadTrait;

    function index(): View {
        return view('admin.product.index');
    }

    function create(): View {
        $stores = Store::select(['name', 'id'])->get();
        $brands = Brand::select(['name', 'id'])->where('is_active', 1)->get();
        $tags = Tag::where('is_active', 1)->get();
        $categories = Category::getNested();
        return view('admin.product.create', compact('stores', 'brands', 'tags', 'categories'));
    }

    function store(ProductStoreRequest $request) {
        $product = new Product();
        $product->name = $request->name;
        $product->slug = $request->slug;
        $product->short_description = $request->short_description;
        $product->description = $request->description;
        $product->sku = $request->sku;
        $product->price = $request->price;
        $product->special_price = $request->special_price;
        $product->special_price_start = $request->from_date;
        $product->special_price_end = $request->to_date;
        $product->qty = $request->quantity;
        $product->manage_stock = $request->has('manage_stock') ? 'yes' : 'no';
        $product->in_stock = $request->in_stock == 'in_stock' ? 1 : 0;
        $product->status = $request->status;
        $product->store_id = $request->store;
        $product->is_featured = $request->has('is_featured') ? 1 : 0;
        $product->is_hot = $request->has('is_hot') ? 1 : 0;
        $product->is_new = $request->has('is_new') ? 1 : 0;
        $product->brand_id = $request->brand;
        $product->save();

        /** Attach categories */
        $product->categories()->sync($request->categories);

        /** Attach tags */
        $product->tags()->sync($request->tags);

        return response()->json([
            'id' => $product->id,
            'redirect_url' => route('admin.products.edit', $product->id) . '#product-images',
            'status' => 'success',
            'message' => 'Product created successfully']);
    }

    function edit(int $id) {
        $product = Product::findOrFail($id);
        $productCategoryIds = $product->categories->pluck('id')->toArray();
        $productTagIds = $product->tags->pluck('id')->toArray();
        $stores = Store::select(['name', 'id'])->get();
        $brands = Brand::select(['name', 'id'])->where('is_active', 1)->get();
        $tags = Tag::where('is_active', 1)->get();
        $categories = Category::getNested();
        $attributesValues = $product?->attributeWithValues ?? [];
        dd($attributesValues);
        return view('admin.product.edit', compact('product', 'productCategoryIds', 'productTagIds', 'stores', 'brands', 'tags', 'categories', 'attributesValues'));
    }

    function update(ProductUpdateRequest $request, int $id) {
        $product = Product::findOrFail($id);
        $product->name = $request->name;
        $product->short_description = $request->short_description;
        $product->description = $request->description;
        $product->sku = $request->sku;
        $product->price = $request->price;
        $product->special_price = $request->special_price;
        $product->special_price_start = $request->from_date;
        $product->special_price_end = $request->to_date;
        $product->qty = $request->quantity;
        $product->manage_stock = $request->has('manage_stock') ? 'yes' : 'no';
        $product->in_stock = $request->in_stock == 'in_stock' ? 1 : 0;
        $product->status = $request->status;
        $product->store_id = $request->store;
        $product->is_featured = $request->has('is_featured') ? 1 : 0;
        $product->is_hot = $request->has('is_hot') ? 1 : 0;
        $product->is_new = $request->has('is_new') ? 1 : 0;
        $product->brand_id = $request->brand;
        $product->save();

        /** Attach categories */
        $product->categories()->sync($request->categories);

        /** Attach tags */
        $product->tags()->sync($request->tags);

        return response()->json([
            'id' => $product->id,
            'status' => 'success',
            'message' => 'Product updated successfully'
        ]);
    }

    function uploadImages(Request $request, Product $product) {
        $request->validate([
            'Image' => ['required', 'image', 'max:3048'],
        ]);

        $filePath = $this->uploadFile($request->file('Image'));

        $productImage = new ProductImage();
        $productImage->product_id = $product->id;
        $productImage->path = $filePath;
        $productImage->order = ProductImage::where('product_id', $product->id)->max('order') + 1;
        $productImage->save();

        return response()->json([
            'status' => 'success',
            'id' => $productImage->id,
            'path' => asset($filePath),
            'message' => 'Image uploaded successfully'
        ]);
    }

    function destroyImage(int $id) {
        $image = ProductImage::findOrFail($id);
        $this->deleteFile($image->path);
        $image->delete();
        return response()->json(['status' => 'success', 'message' => 'Image deleted successfully']);
    }

    function imagesReorder(Request $request) {
        foreach($request->images as $image) {
            ProductImage::where('id', $image['id'])->update(['order' => $image['order']]);
        }
    }

    function storeAttributes(Request $request, Product $product) {
        $request->validate([
            'attribute_name' => ['required', 'string', 'max:255'],
            'attribute_type' => ['required', 'string', 'in:text,color'],
        ]);
        $attribute = new Attribute();
        $attribute->name = $request->attribute_name;
        $attribute->type = $request->attribute_type;
        $attribute->save();
        $this->addAttributesValue($attribute, $request, $product);
        return response()->json([
            'status' => 'success',
            'attribute' => $attribute,
            'message' => 'Attribute created successfully'
        ]);
    }

    function addAttributesValue(Attribute $attribute, Request $request, Product $product) {
        $labels = $request->label ?? [];
        foreach ($labels as $index => $label) {
            if (empty($label)) continue;
            $attributeValue = new AttributeValue();
            $attributeValue->attribute_id = $attribute->id;
            $attributeValue->value = $label;
            $attributeValue->color = $request->color_value[$index] ?? null;
            $attributeValue->save();

            // link to product
            DB::table('product_attribute_values')->insert([
                'product_id' => $product->id,
                'attribute_id' => $attribute->id,
                'attribute_value_id' => $attributeValue->id,
            ]);
        }
    }
}
