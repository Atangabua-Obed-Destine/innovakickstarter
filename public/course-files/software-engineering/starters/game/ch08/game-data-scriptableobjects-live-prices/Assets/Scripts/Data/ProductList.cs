using System;

// These classes must mirror the JSON from GET https://innovakickstarter.com/api/course/nkwen/products
// Open that address in your browser first and look at the keys.
// Rules for JsonUtility:
//   - it fills PUBLIC FIELDS (not properties) whose names match the JSON keys EXACTLY, including _ and capitals;
//   - keys you do not list are simply ignored;
//   - it cannot read a bare list or a Dictionary.

/// <summary>The whole answer from the API.</summary>
[Serializable]
public class ProductList
{
    // The list itself is given. Its name matches the "products" key in the JSON.
    public Product[] products;

    // TODO 3: add the other two top-level keys you see in the JSON (a whole number and a text).
}

/// <summary>One product as the API sends it (not the same thing as our ProductData asset).</summary>
[Serializable]
public class Product
{
    // TODO 4: one public field per key in a product: id, sku, name, category, unit, the price,
    //         "stock" (type BranchStock, below) and the reorder level.
    //         Copy the key names from the JSON exactly; do not "tidy" them.
}

/// <summary>The "stock" object. Its keys are always the same four branch codes.</summary>
[Serializable]
public class BranchStock
{
    // TODO 5: one int field per branch code you see in the JSON.
}
