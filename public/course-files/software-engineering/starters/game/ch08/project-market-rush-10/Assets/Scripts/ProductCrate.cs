using MarketRush.Logic;
using TMPro;
using UnityEngine;

// A crate of one Nkwen Traders product. It now holds stock in an Inventory (plain C#) and shows
// OK / LOW / RESTOCK with a coloured light, using the Chapter 1 rule (StockRules).
public class ProductCrate : MonoBehaviour
{
    public const int StartStock = 5;
    public const int ReorderLevel = 2;   // the game's reorder level (the real shop uses each product's own)

    [SerializeField] private ProductData product;
    [SerializeField] private SpriteRenderer stockLight;   // a small circle on the crate
    [SerializeField] private TMP_Text countText;          // a TextMeshPro (world space) on the crate
    [SerializeField] private Color okColour = new Color(0.30f, 0.75f, 0.35f);
    [SerializeField] private Color lowColour = new Color(0.95f, 0.70f, 0.15f);
    [SerializeField] private Color restockColour = new Color(0.90f, 0.25f, 0.20f);

    private readonly Inventory inventory = new Inventory();

    public ProductData Product => product;
    public int ProductId => product.id;
    public string DisplayName => product.displayName;
    public int PriceFcfa => product.priceFcfa;
    public Color Colour => product.colour;
    public int Quantity => inventory.Quantity(product.id);
    public StockStatus Status => inventory.Status(product.id, ReorderLevel);

    private void Start()
    {
        SpriteRenderer sprite = GetComponent<SpriteRenderer>();
        if (sprite != null)
        {
            if (product.sprite != null)
            {
                sprite.sprite = product.sprite;
            }
            sprite.color = product.colour;
        }
        ShowStock();
    }

    // Start of a day: back to StartStock items.
    public void Refill()
    {
        // TODO 5: top the crate up to StartStock (Restock only the missing items, and only if any are missing).
        ShowStock();
    }

    // The shopkeeper picks up one item. False when the crate is empty.
    public bool TryTakeOne()
    {
        if (!inventory.TryTake(product.id))
        {
            return false;
        }
        ShowStock();
        return true;
    }

    public void AddStock(int amount)
    {
        inventory.Restock(product.id, amount);
        ShowStock();
    }

    private void ShowStock()
    {
        // TODO 6: colour the stock light from Status (OK, LOW or RESTOCK) using the three colours above,
        //         and show the quantity in countText. This runs only when the stock changes, never every frame.
    }
}
