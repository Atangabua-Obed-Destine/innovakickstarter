using UnityEngine;

/// <summary>One Nkwen product in the game, saved as an asset.
/// TODO 1: add the attribute that puts "Market Rush > Product" in the Assets > Create menu
///         ([CreateAssetMenu] with fileName and menuName).
/// The values here are the shelf prices; live prices never overwrite them.</summary>
public class ProductData : ScriptableObject
{
    // TODO 2: five public fields, in this order:
    //   id           (whole number: the product's id in the Nkwen API)
    //   displayName  (text shown to the player)
    //   priceFcfa    (whole number: the shelf price in FCFA)
    //   sprite       (a Sprite for the crate and the customer's bubble)
    //   colour       (a Color, white by default)
    // Add a [Tooltip("...")] above id and priceFcfa to help whoever fills in the assets.
}
