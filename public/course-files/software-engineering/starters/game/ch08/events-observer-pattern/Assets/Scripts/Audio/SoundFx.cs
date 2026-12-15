using UnityEngine;

/// <summary>Plays a sound for each sale and each lost customer.
/// DayController does not know this script exists: it only raises events.</summary>
public class SoundFx : MonoBehaviour
{
    [SerializeField] private DayController day;
    [SerializeField] private AudioSource source;
    [SerializeField] private AudioClip saleClip;
    [SerializeField] private AudioClip lostClip;

    private void OnEnable()
    {
        // TODO 3: subscribe PlaySale to day.SaleMade and PlayLost to day.CustomerLost (+=).
    }

    private void OnDisable()
    {
        // TODO 4: unsubscribe both (-=). Every += needs a matching -=.
    }

    // The parameters must match the event: SaleMade sends (product id, amount).
    private void PlaySale(int productId, int amount) => source.PlayOneShot(saleClip);

    private void PlayLost() => source.PlayOneShot(lostClip);
}
