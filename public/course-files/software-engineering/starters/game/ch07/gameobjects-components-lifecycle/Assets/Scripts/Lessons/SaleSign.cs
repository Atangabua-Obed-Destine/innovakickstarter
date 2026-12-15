using UnityEngine;

// The "SALE" sign over the stall turns slowly to catch customers' eyes.
public class SaleSign : MonoBehaviour
{
    [SerializeField] private float degreesPerSecond = 45f;

    private void Update()
    {
        // This turns the sign by degreesPerSecond EVERY FRAME. Press Play: it spins far too fast,
        // and faster on a fast laptop than on a slow one.
        // TODO 6: make it turn by degreesPerSecond every SECOND, whatever the frame rate.
        transform.Rotate(0f, 0f, degreesPerSecond);
    }
}
