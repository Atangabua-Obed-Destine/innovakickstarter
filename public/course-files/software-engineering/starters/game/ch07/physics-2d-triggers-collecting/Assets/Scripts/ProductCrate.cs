using UnityEngine;

// A crate of one Nkwen Traders product.
// Put it on a GameObject that has a SpriteRenderer, a trigger collider (Is Trigger ticked) and the tag "Crate".
// This file is ready: you do not need to change it.
public class ProductCrate : MonoBehaviour
{
    [SerializeField] private int productId = 1;
    [SerializeField] private string displayName = "Bread (loaf)";
    [SerializeField] private int priceFcfa = 600;
    [SerializeField] private Color colour = new Color(0.82f, 0.56f, 0.27f);

    // Read-only properties: other scripts can read these values but not change them.
    public int ProductId => productId;
    public string DisplayName => displayName;
    public int PriceFcfa => priceFcfa;
    public Color Colour => colour;

    private void Start()
    {
        // Paint the crate in its product's colour, so players can match crates and customers.
        SpriteRenderer sprite = GetComponent<SpriteRenderer>();
        if (sprite != null)
        {
            sprite.color = colour;
        }
    }
}
