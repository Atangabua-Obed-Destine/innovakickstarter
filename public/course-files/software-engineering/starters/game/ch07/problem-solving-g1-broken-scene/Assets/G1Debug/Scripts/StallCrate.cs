using UnityEngine;

// One product crate in Ayuk's test stall. (This file has no bug.)
public class StallCrate : MonoBehaviour
{
    public int productId = 1;
    public string displayName = "Bread (loaf)";
    public int price = 600;
    public Color colour = new Color(0.82f, 0.56f, 0.27f);

    private void Start()
    {
        GetComponent<SpriteRenderer>().color = colour;
    }
}
